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
            array_push($violations, ...$this->labelViolations($view, $source));
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function a_label_must_target_a_labelable_element(): void
    {
        $this->assertSame(
            ['fixture: no labelable control with id amount'],
            $this->labelViolations('fixture', '<label for="amount">Amount</label><span id="amount">10</span>'),
        );
        $this->assertSame(
            ['fixture: no labelable control with id token'],
            $this->labelViolations('fixture', '<label for="token">Token</label><input type="hidden" id="token">'),
        );
        $this->assertSame([], $this->labelViolations('fixture', '<label for="amount">Amount</label><input type="number" id="amount">'));
        $this->assertSame([], $this->labelViolations('fixture', '<label>Amount <select name="amount"></select></label>'));
    }

    #[Test]
    public function every_visible_control_has_an_accessible_name(): void
    {
        $violations = [];

        foreach ($this->bladeSources() as $view => $source) {
            array_push($violations, ...$this->unnamedControls($view, $source));
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function an_accessible_name_must_be_nonempty_or_reference_an_existing_element(): void
    {
        $this->assertSame(['fixture: <input type="text" aria-label="">'], $this->unnamedControls('fixture', '<input type="text" aria-label="">'));
        $this->assertSame(['fixture: <input type="text" title=" ">'], $this->unnamedControls('fixture', '<input type="text" title=" ">'));
        $this->assertSame(
            ['fixture: <input type="text" aria-labelledby="missing">'],
            $this->unnamedControls('fixture', '<input type="text" aria-labelledby="missing">'),
        );
        $this->assertSame([], $this->unnamedControls('fixture', '<input type="text" aria-label="Amount">'));
        $this->assertSame([], $this->unnamedControls('fixture', '<span id="amount-label">Amount</span><input type="text" aria-labelledby="amount-label">'));
        $this->assertSame([], $this->unnamedControls('fixture', '<label for="amount">Amount</label><input type="text" id="amount">'));
        $this->assertSame([], $this->unnamedControls('fixture', '<label>Amount <input type="text"></label>'));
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
    private function labelViolations(string $view, string $source): array
    {
        $violations = [];
        $ids = $this->labelableIds($source);
        preg_match_all('/<label\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/label>/s', $source, $labels, PREG_SET_ORDER);

        foreach ($labels as [, $attributes, $content]) {
            if (preg_match('/(?<![\w:-])for="([^"]*)"/', $attributes, $matches) !== 1) {
                if (preg_match(self::CONTROL_PATTERN, $content) !== 1) {
                    $violations[] = $view.': label without control: '.trim($content);
                }

                continue;
            }

            if (! str_contains($matches[1], '{{') && ! in_array($matches[1], $ids, true)) {
                $violations[] = $view.': no labelable control with id '.$matches[1];
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function unnamedControls(string $view, string $source): array
    {
        $violations = [];
        $ids = $this->staticIds($source);
        preg_match_all('/<label\b[^>]*\bfor="([^"]*)"/', $source, $labelTargets);
        preg_match_all('/<label\b.*?<\/label>/s', $source, $wrappingLabels, PREG_OFFSET_CAPTURE);
        preg_match_all('/<(?:input|select|textarea)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $source, $controls, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($controls as [[$control, $offset], [$attributes]]) {
            if (preg_match('/type="(hidden|submit|button|reset|image)"|name="website"/', $attributes) === 1) {
                continue;
            }

            if (preg_match('/(?<![\w:-])(?:aria-label|title)="\s*[^"\s][^"]*"/', $attributes) === 1) {
                continue;
            }

            if (preg_match('/aria-labelledby="([^"]*)"/', $attributes, $labelledBy) === 1) {
                $references = preg_split('/\s+/', trim($labelledBy[1]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $hasValidReferences = $references !== [] && array_diff(
                    array_filter($references, fn (string $reference): bool => ! str_contains($reference, '{{')),
                    $ids,
                ) === [];

                if ($hasValidReferences) {
                    continue;
                }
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

        return $violations;
    }

    /**
     * Ids of the elements a label can target: button, meter, output, progress, select, textarea and non-hidden inputs.
     *
     * @return list<string>
     */
    private function labelableIds(string $source): array
    {
        preg_match_all('/<(?:input|button|meter|output|progress|select|textarea)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $source, $elements);

        $ids = [];

        foreach ($elements[1] as $attributes) {
            if (preg_match('/type="hidden"/', $attributes) !== 1 && preg_match('/(?<![\w:-])id="([^"]*)"/', $attributes, $id) === 1) {
                $ids[] = $id[1];
            }
        }

        return $ids;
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
