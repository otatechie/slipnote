<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Who runs the site, how to reach them, and how soon takedowns are reviewed.
 * The contact and the review time come from config, since SlipNote is
 * self-hostable and no deployment should inherit another's promise.
 */
class OperatorIdentityTest extends TestCase
{
    public function test_lecturers_and_terms_state_the_takedown_turnaround(): void
    {
        config(['noteshare.takedown_turnaround' => '3 working days']);

        $this->get('/lecturers')->assertOk()->assertSee('We review it within 3 working days.', false);
        $this->get('/terms')->assertOk()->assertSee('reviews reports within 3 working days', false);
    }

    public function test_the_about_page_says_who_runs_it_and_who_pays(): void
    {
        config(['noteshare.contact_email' => 'hello@example.com']);

        $this->get('/about')->assertOk()
            ->assertSee('Ato Augustine')
            ->assertSee('I pay for the server myself.')
            ->assertSee('class boards will still be free.')
            ->assertSee('href="'.route('start').'"', false)
            ->assertSee('mailto:hello@example.com', false);

        config(['noteshare.contact_email' => null]);
        $this->get('/about')->assertOk()->assertDontSee('mailto:', false);
    }

    public function test_the_about_page_is_reached_from_the_footer_and_the_lecturers_page(): void
    {
        $link = 'href="'.route('about').'"';

        $this->get('/')->assertOk()->assertSee($link, false);
        $this->get('/lecturers')->assertOk()
            ->assertSee('run by one person, not by a university')
            ->assertSee('Who runs it, and who pays');
    }

    public function test_the_footer_carries_this_years_colophon(): void
    {
        $this->get('/')->assertOk()->assertSee('&copy; '.date('Y').' SlipNote', false);
    }

    public function test_privacy_says_who_to_write_to(): void
    {
        config(['noteshare.contact_email' => 'help@example.org']);
        $this->get('/privacy')->assertOk()->assertSee('mailto:help@example.org', false);

        config(['noteshare.contact_email' => null]);
        $this->get('/privacy')->assertOk()
            ->assertDontSee('mailto:', false)
            ->assertSee('contact the operator of this site');
    }
}
