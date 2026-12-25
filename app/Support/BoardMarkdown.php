<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Material;
use App\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A board and its courses as Markdown: what a visitor with the link sees,
 * never anything only the owner or an uploader holds.
 */
class BoardMarkdown
{
    /** @param  Collection<int, Course>  $courses  with materials_count */
    public static function board(Workspace $workspace, Collection $courses): string
    {
        [$past, $current] = $courses->partition(fn (Course $course) => $course->past_at !== null);

        $out = [
            '# '.Markdown::escape($workspace->name),
            '',
            'A SlipNote board: a class’s notes, slides and past papers, sorted by course. Anyone with this link can open the courses and download the files.',
            '',
            '## Courses',
            '',
        ];

        if ($current->isEmpty()) {
            $out[] = $past->isEmpty() ? 'No courses yet.' : 'No current courses.';
        }
        foreach ($current as $course) {
            $out[] = self::courseLine($workspace, $course);
        }

        if ($past->isNotEmpty()) {
            array_push($out, '', '## Past courses', '');
            foreach ($past as $course) {
                $out[] = self::courseLine($workspace, $course);
            }
        }

        $out[] = '';
        $out[] = 'Open a course’s link the same way to list its files.';

        return implode("\n", $out)."\n";
    }

    private static function courseLine(Workspace $workspace, Course $course): string
    {
        $count = (int) $course->materials_count;

        return '- ['.Markdown::escape(self::courseName($course)).']('.self::courseUrl($workspace, $course).') · '
            .($count === 0 ? 'no files yet' : ($count === 1 ? '1 file' : "{$count} files"));
    }

    /** @param  Collection<int, Material>  $materials  in the order the course page shows them */
    public static function course(Workspace $workspace, Course $course, Collection $materials): string
    {
        $board = route('courses.index', ['workspace' => $workspace->slug]);
        $out = [
            '# '.Markdown::escape(self::courseName($course)),
            '',
            'A course on the SlipNote board ['.Markdown::escape($workspace->name).']('.$board.'). '
                .'Its files were added by the class and aren’t checked for viruses.',
        ];

        foreach (Material::SECTIONS as $section => $label) {
            $here = $materials->where('section', $section);
            $out[] = '';
            $out[] = '## '.$label;
            $out[] = '';

            if ($here->isEmpty()) {
                $out[] = 'No files yet.';

                continue;
            }

            foreach ($here as $material) {
                $name = Markdown::escape($material->displayName());
                $url = $material->downloadUrl();
                $out[] = '- '.($url ? "[{$name}]({$url})" : $name)
                    .' · '.$material->fileTypeLabel()
                    .' · '.self::size((int) $material->file_size)
                    .' · added '.$material->created_at->toDateString()
                    .($material->pinned_at ? ' · pinned' : '');
            }

            $out[] = '';
            $out[] = '[All '.Str::lower($label).' in one zip]('.route('course.download-section', [
                'workspace' => $workspace->slug,
                'slug' => $course->slug,
                'section' => $section,
            ]).')';
        }

        return implode("\n", $out)."\n";
    }

    /** As the board shows it: the code, then the name when there's one apart from it. */
    private static function courseName(Course $course): string
    {
        return $course->title !== $course->code ? "{$course->code}: {$course->title}" : $course->code;
    }

    private static function courseUrl(Workspace $workspace, Course $course): string
    {
        return route('course.show', ['workspace' => $workspace->slug, 'slug' => $course->slug]);
    }

    private static function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1).' MB'
            : max(1, (int) round($bytes / 1024)).' KB';
    }
}
