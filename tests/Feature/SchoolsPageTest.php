<?php

namespace Tests\Feature;

use App\Mail\SchoolEnquiry;
use App\Models\Suggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SchoolsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    /** A form opened $secondsAgo, as a person would send it. */
    private function form(array $fields = [], int $secondsAgo = 30): array
    {
        return $fields + [
            'started' => Crypt::encryptString((string) (time() - $secondsAgo)),
            'school' => 'St. Mary’s Basic School',
            'contact' => '+233 20 000 0000',
            'name' => 'Mrs Asante, Head of English',
            'classes' => 12,
            'message' => 'We have three Grade 5 classes on boards already.',
        ];
    }

    // --- A copy to the support inbox ---

    private function mailOn(): void
    {
        config(['mail.default' => 'smtp', 'noteshare.contact_email' => 'support@example.com']);
        Mail::fake();
    }

    public function test_an_enquiry_is_emailed_to_the_support_inbox_and_reply_answers_the_school(): void
    {
        $this->mailOn();

        $this->post('/schools', $this->form(['contact' => 'asante@stmarys.example', 'website' => '']))
            ->assertRedirect();

        Mail::assertSent(SchoolEnquiry::class, function (SchoolEnquiry $mail) {
            $mail->assertTo('support@example.com');
            $mail->assertHasReplyTo('asante@stmarys.example');
            $mail->assertHasSubject('School enquiry: St. Mary’s Basic School');
            $mail->assertSeeInText('Mrs Asante, Head of English');
            $mail->assertSeeInText('We have three Grade 5 classes on boards already.');
            // Plain text carries the school's words as typed, not as HTML entities.
            $mail->assertDontSeeInText('&#');

            return true;
        });
        $this->assertSame(1, Suggestion::count());
    }

    public function test_a_phone_number_is_shown_but_isnt_a_reply_address(): void
    {
        $this->mailOn();

        $this->post('/schools', $this->form());

        Mail::assertSent(SchoolEnquiry::class, function (SchoolEnquiry $mail) {
            $mail->build();
            $mail->assertSeeInText('+233 20 000 0000');

            return $mail->replyTo === [];
        });
    }

    public function test_no_email_for_bots_a_full_mail_budget_mail_off_or_no_inbox(): void
    {
        $this->mailOn();
        // A bot that fills the hidden field: told it worked, nothing kept or sent.
        $this->post('/schools', $this->form(['website' => 'http://spam.example']));
        Mail::assertNothingSent();

        // Over the day's mail budget: kept on the dashboard, not emailed.
        config(['noteshare.mail_daily_limit' => 0]);
        $this->post('/schools', $this->form());
        $this->assertSame(1, Suggestion::count());
        Mail::assertNothingSent();

        // Mail off, or no support address set.
        config(['noteshare.mail_daily_limit' => 100, 'mail.default' => 'log']);
        $this->post('/schools', $this->form(['school' => 'Hilltop Academy']));
        config(['mail.default' => 'smtp', 'noteshare.contact_email' => null]);
        $this->post('/schools', $this->form(['school' => 'Riverside School']));
        Mail::assertNothingSent();
        // Each real enquiry was kept, so none was simply stopped by the form's own limits.
        $this->assertSame(3, Suggestion::count());
    }

    public function test_the_page_explains_schools_and_carries_a_fresh_form(): void
    {
        $this->get('/schools')->assertOk()
            ->assertSee('For schools')
            ->assertSee('Become a pilot school')
            // The offer is a public promise; changing it is a business decision, not a copy edit.
            ->assertSee('Pilot schools get a lower price for life.')
            ->assertSee('Replying doesn’t commit you to anything')
            ->assertSee('Each teacher manages their own class’s board')
            ->assertSee('The school stays in control when staff leave or lose a link')
            ->assertSee('name="started"', false)
            ->assertSee('name="website"', false);
    }

    public function test_under_13s_are_allowed_only_through_a_locked_teacher_board(): void
    {
        $this->get('/schools')->assertOk()->assertSee('Teaching children under 13?');
        $this->get('/terms')->assertOk()->assertSee('A board used by children under 13 must be run by a teacher, with uploads locked');
        $this->get('/privacy')->assertOk()
            ->assertSee('Children under 13 may use it only through a board a teacher runs with uploads locked')
            ->assertDontSee('higher or further education');
    }

    public function test_the_operator_sees_a_school_s_request_as_an_enquiry(): void
    {
        config(['noteshare.operator_secret' => 'op-secret']);
        $this->post('/schools', $this->form());
        // Newer than the enquiry, and still listed under it.
        $this->travel(5)->minutes();
        Suggestion::create(['message' => 'Dark mode please', 'page' => '/start']);

        $this->withSession(['operator_fp' => hash('sha256', 'op-secret')])
            ->get(route('operator.dashboard', ['tab' => 'suggestions']))
            ->assertOk()
            ->assertSee('St. Mary’s Basic School · Mrs Asante, Head of English · 12 classes')
            ->assertSee('We have three Grade 5 classes on boards already.')
            ->assertSeeInOrder(['School enquiries', 'St. Mary’s Basic School', 'Other messages', 'Dark mode please'])
            ->assertSee('href="tel:+233200000000"', false)
            ->assertDontSee('School: St. Mary’s');
    }

    public function test_a_school_enquiry_splits_back_into_its_fields(): void
    {
        $only = new Suggestion(['message' => 'School: Hilltop Academy', 'page' => '/schools']);
        $this->assertSame(['school' => 'Hilltop Academy', 'from' => null, 'classes' => null, 'ref' => null, 'message' => ''], $only->schoolEnquiry());

        // An ordinary suggestion, even one sent from /schools, isn't an enquiry.
        $this->assertNull((new Suggestion(['message' => 'Nice page', 'page' => '/schools']))->schoolEnquiry());
        $this->assertNull((new Suggestion(['message' => 'School: X', 'page' => '/start']))->schoolEnquiry());
    }

    public function test_an_enquiry_says_which_link_brought_the_school(): void
    {
        config(['noteshare.operator_secret' => 'op-secret']);
        // The ref is kept when the page is opened with it, then sent with the form.
        $this->get('/schools?ref=via-whatsapp')->assertCookie('slipnote_ref', 'via-whatsapp');
        $this->withCookie('slipnote_ref', 'via-whatsapp')->post('/schools', $this->form());
        $this->flushHeaders();

        $this->assertSame('via-whatsapp', Suggestion::firstOrFail()->schoolEnquiry()['ref']);
        $this->withSession(['operator_fp' => hash('sha256', 'op-secret')])
            ->get(route('operator.dashboard', ['tab' => 'suggestions']))
            // A channel reads "via whatsapp", not "via via-whatsapp".
            ->assertSee('<span>via whatsapp</span>', false)
            ->assertDontSee('via via-')
            ->assertDontSee('Ref: via-whatsapp');
    }

    public function test_an_enquiry_without_a_ref_has_none(): void
    {
        $this->post('/schools', $this->form());

        $this->assertNull(Suggestion::firstOrFail()->schoolEnquiry()['ref']);
        $this->assertStringNotContainsString('Ref:', Suggestion::firstOrFail()->message);
    }

    public function test_a_school_s_request_lands_with_the_suggestions(): void
    {
        $this->post('/schools', $this->form())
            ->assertRedirect(route('schools').'#ask')
            ->assertSessionHas('sent', true);

        $s = Suggestion::sole();
        $this->assertSame('/schools', $s->page);
        $this->assertSame('+233 20 000 0000', $s->reply_to);
        $this->assertStringContainsString('School: St. Mary’s Basic School', $s->message);
        $this->assertStringContainsString('From: Mrs Asante, Head of English', $s->message);
        $this->assertStringContainsString('Classes: 12', $s->message);

        $this->get('/schools')->assertSee('Thanks. We’ll be in touch soon.');
    }

    public function test_bots_are_told_it_worked_and_nothing_is_kept(): void
    {
        // The hidden field, a form sent faster than anyone types, and a forged or missing timestamp.
        foreach ([$this->form(['website' => 'http://spam.example']), $this->form([], 1),
            $this->form(['started' => 'not-a-token']), array_diff_key($this->form(), ['started' => 1])] as $input) {
            $this->post('/schools', $input)->assertRedirect(route('schools').'#ask')->assertSessionHas('sent', true);
        }

        $this->assertSame(0, Suggestion::count());
    }

    public function test_a_school_and_a_way_to_reply_are_needed(): void
    {
        $this->post('/schools', $this->form(['school' => '', 'contact' => '']))
            ->assertSessionHasErrors(['school', 'contact']);
        $this->assertSame(0, Suggestion::count());
    }

    public function test_link_stuffed_messages_are_refused(): void
    {
        $this->post('/schools', $this->form(['message' => 'http://a.example http://b.example http://c.example']))
            ->assertSessionHasErrors('message');
        $this->assertSame(0, Suggestion::count());
    }

    public function test_one_sender_gets_three_an_hour(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post('/schools', $this->form(['school' => "School {$i}"]))->assertSessionHasNoErrors();
        }
        $this->post('/schools', $this->form(['school' => 'School 4']))->assertSessionHasErrors('school');

        $this->assertSame(3, Suggestion::count());
    }

    public function test_html_is_stripped_before_it_is_kept(): void
    {
        $this->post('/schools', $this->form(['school' => '<b>Bold</b> Academy', 'message' => '<script>x</script>Hi']));

        $this->assertStringNotContainsString('<', Suggestion::sole()->message);
    }
}
