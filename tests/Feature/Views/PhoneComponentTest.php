<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhoneComponentTest extends TestCase
{
    #[Test]
    public function it_renders_the_label_the_value_and_the_extra_attributes(): void
    {
        $html = (string) $this->withViewErrors([])->blade('<x-phone name="mobile" label="Mobile" value="+34600123456" icon="las la-mobile" maxlength="15" class="form-control-lg" />');

        $this->assertStringContainsString('<label for="mobile" class="label-control">Mobile</label>', $html);
        $this->assertStringContainsString('<i class="las la-mobile"></i>', $html);
        $this->assertSame(1, preg_match('/<input[^>]*>/', $html, $input));
        foreach (['type="tel"', 'name="mobile"', 'id="mobile"', 'value="+34600123456"', 'data-phone', 'maxlength="15"', 'class="form-control form-control-lg"'] as $attribute) {
            $this->assertStringContainsString($attribute, $input[0]);
        }
    }

    #[Test]
    public function the_icon_and_the_limit_are_optional(): void
    {
        $this->withViewErrors([])->blade('<x-phone name="phone" label="Phone" />')
            ->assertDontSee('input-group', false)
            ->assertDontSee('maxlength=', false);
    }

    #[Test]
    public function it_shows_the_validation_error_of_its_field(): void
    {
        $this->withViewErrors(['phone' => 'The phone is too long.'])
            ->blade('<x-phone name="phone" label="Phone" />')
            ->assertSee('is-invalid', false)
            ->assertSee('The phone is too long.');

        $this->withViewErrors(['phone' => 'The phone is too long.'])
            ->blade('<x-phone name="mobile" label="Mobile" />')
            ->assertDontSee('is-invalid', false);
    }

    #[Test]
    public function the_paste_script_loads_once_in_a_form_with_several_phones(): void
    {
        $html = (string) $this->get('/lead/create')->assertOk()->getContent();

        $this->assertSame(3, preg_match_all('/<input[^>]*\bdata-phone\b/', $html));
        $this->assertSame(1, substr_count($html, "addEventListener('paste'"));
    }

    #[Test]
    public function every_phone_input_uses_the_component(): void
    {
        $violations = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if ($file->getRelativePathname() !== 'components/phone.blade.php' && preg_match('/type="tel"|\'type\' => \'tel\'/', $file->getContents()) === 1) {
                $violations[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function a_bank_phone_longer_than_its_column_is_rejected(): void
    {
        $this->post('/bank/save', ['name' => 'Bank', 'country_id' => 'es', 'bic' => 'CAIXESBBXXX', 'phone' => '+541112345678901'])
            ->assertSessionHasErrors('phone');
    }
}
