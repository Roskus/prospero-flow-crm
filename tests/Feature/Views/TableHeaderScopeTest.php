<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TableHeaderScopeTest extends TestCase
{
    private const string HEADER_PATTERN = '/<th\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/th>/s';

    #[Test]
    public function every_table_header_declares_its_scope(): void
    {
        $violations = [];

        foreach ($this->bladeSources() as $view => $source) {
            array_push($violations, ...$this->headersWithoutScope($view, $source));
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function a_scope_must_be_one_of_the_html_values(): void
    {
        $this->assertSame(['fixture: <th>'], $this->headersWithoutScope('fixture', '<th>Name</th>'));
        $this->assertSame(['fixture: <th scope="column">'], $this->headersWithoutScope('fixture', '<th scope="column">Name</th>'));
        $this->assertSame([], $this->headersWithoutScope('fixture', '<th scope="col">Name</th><th scope="row">Total</th>'));
        $this->assertSame([], $this->headersWithoutScope('fixture', '<th scope="rowgroup" colspan="3">Group</th><th class="x" scope="colgroup">Group</th>'));
    }

    #[Test]
    public function every_table_header_has_text(): void
    {
        $violations = [];

        foreach ($this->bladeSources() as $view => $source) {
            array_push($violations, ...$this->headersWithoutText($view, $source));
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function a_header_with_only_an_icon_or_spaces_has_no_text(): void
    {
        $this->assertSame(['fixture: <th scope="col">'], $this->headersWithoutText('fixture', '<th scope="col"></th>'));
        $this->assertSame(['fixture: <th scope="col">'], $this->headersWithoutText('fixture', '<th scope="col">&nbsp; </th>'));
        $this->assertSame(['fixture: <th scope="col">'], $this->headersWithoutText('fixture', '<th scope="col"><i class="las la-paperclip"></i></th>'));
        $this->assertSame([], $this->headersWithoutText('fixture', '<th scope="col"><span class="visually-hidden">{{ __(\'Actions\') }}</span></th>'));
        $this->assertSame([], $this->headersWithoutText('fixture', '<th scope="col">#</th>'));
    }

    /**
     * @return list<string>
     */
    private function headersWithoutScope(string $view, string $source): array
    {
        preg_match_all(self::HEADER_PATTERN, $source, $headers, PREG_SET_ORDER);

        $violations = [];

        foreach ($headers as [, $attributes]) {
            if (preg_match('/\bscope="(?:col|row|colgroup|rowgroup)"/', $attributes) !== 1) {
                $violations[] = $view.': <th'.$attributes.'>';
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function headersWithoutText(string $view, string $source): array
    {
        preg_match_all(self::HEADER_PATTERN, $source, $headers, PREG_SET_ORDER);

        $violations = [];

        foreach ($headers as [, $attributes, $content]) {
            $text = str_replace('&nbsp;', '', strip_tags($content));

            if (trim($text) === '') {
                $violations[] = $view.': <th'.$attributes.'>';
            }
        }

        return $violations;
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
}
