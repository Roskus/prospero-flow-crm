<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FormLabelTest extends TestCase
{
    private const string CONTROL_PATTERN = '/<(input|select|textarea)\b/';

    #[Test]
    public function every_label_is_associated_with_a_control(): void
    {
        $violations = [];

        foreach ($this->bladeSources() as $view => $source) {
            $ids = $this->staticIds($source);
            preg_match_all('/<label\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/label>/s', $source, $labels, PREG_SET_ORDER);

            foreach ($labels as [, $attributes, $content]) {
                if (preg_match('/(?<![\w:-])for="([^"]*)"/', $attributes, $matches) !== 1) {
                    if (preg_match(self::CONTROL_PATTERN, $content) !== 1) {
                        $violations[] = $view.': label without control: '.trim($content);
                    }

                    continue;
                }

                if (! str_contains($matches[1], '{{') && ! in_array($matches[1], $ids, true)) {
                    $violations[] = $view.': no control with id '.$matches[1];
                }
            }
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function every_visible_control_has_an_accessible_name(): void
    {
        $violations = [];

        foreach ($this->bladeSources() as $view => $source) {
            preg_match_all('/<label\b[^>]*\bfor="([^"]*)"/', $source, $labelTargets);
            preg_match_all('/<label\b.*?<\/label>/s', $source, $wrappingLabels, PREG_OFFSET_CAPTURE);
            preg_match_all('/<(?:input|select|textarea)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $source, $controls, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($controls as [[$control, $offset], [$attributes]]) {
                if (preg_match('/type="(hidden|submit|button|reset|image)"|aria-label(ledby)?=|\btitle=|name="website"/', $attributes) === 1) {
                    continue;
                }

                if (preg_match('/(?<![\w:-])id="([^"]*)"/', $attributes, $id) === 1 && in_array($id[1], $labelTargets[1], true)) {
                    continue;
                }

                foreach ($wrappingLabels[0] as [$label, $labelOffset]) {
                    if ($offset > $labelOffset && $offset < $labelOffset + strlen($label)) {
                        continue 2;
                    }
                }

                $violations[] = $view.': '.$control;
            }
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function no_element_uses_a_generic_id(): void
    {
        $violations = [];

        foreach ($this->bladeSources() as $view => $source) {
            foreach ($this->staticIds($source) as $id) {
                if (preg_match('/^(id|basic-addon\d*|dropdown(User)?\d+)$/', $id) === 1) {
                    $violations[] = $view.': '.$id;
                }
            }
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function the_duplicate_email_popup_does_not_reuse_the_recipient_id_of_the_email_form(): void
    {
        $sources = $this->bladeSources();

        $this->assertSame([], array_values(array_intersect(
            $this->staticIds($sources['email/email.blade.php']),
            $this->staticIds($sources['email/popup/duplicate.blade.php']),
        )));
    }

    /**
     * @return array<string, string>
     */
    private function bladeSources(): array
    {
        $sources = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $sources[$file->getRelativePathname()] = (string) preg_replace('/{{--.*?--}}/s', '', $file->getContents());
            }
        }

        return $sources;
    }

    /**
     * @return list<string>
     */
    private function staticIds(string $source): array
    {
        preg_match_all('/(?<![\w:-])id="([^"]*)"/', $source, $matches);

        return $matches[1];
    }
}
