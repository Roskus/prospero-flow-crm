<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Setters that clean the data of leads and customers before it is stored, whatever form, import or API sends it.
 */
trait ProspectAttributes
{
    /**
     * Stores only the digits and the leading plus sign, without spaces, dots, dashes, slashes or brackets.
     */
    protected function phone(): Attribute
    {
        return $this->phoneNumber();
    }

    /**
     * Stores only the digits and the leading plus sign, like phone.
     */
    protected function phone2(): Attribute
    {
        return $this->phoneNumber();
    }

    /**
     * Stores only the digits and the leading plus sign, like phone.
     */
    protected function mobile(): Attribute
    {
        return $this->phoneNumber();
    }

    /**
     * Drops the trailing slash so the same site is always stored the same way.
     */
    protected function website(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : rtrim($value, '/'),
        );
    }

    /**
     * Keeps a lowercase ISO 3166-1 alpha-2 code; anything else, such as a country name, is stored empty.
     */
    protected function countryId(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => match (true) {
                $value === null => null,
                strlen(trim($value)) === 2 => strtolower(trim($value)),
                default => '',
            },
        );
    }

    /**
     * Accepts a comma separated text or a list, trims every tag and drops the empty ones; no tags are stored as null.
     */
    protected function tags(): Attribute
    {
        return Attribute::make(
            set: function (string|array|null $value): ?string {
                $tags = is_string($value) ? explode(',', $value) : ($value ?? []);
                $tags = array_values(array_filter(array_map(trim(...), $tags), fn (string $tag): bool => $tag !== ''));

                return $tags === [] ? null : json_encode($tags);
            },
        );
    }

    /**
     * Stores an empty second email as null.
     */
    protected function email2(): Attribute
    {
        return $this->nullWhenEmpty();
    }

    /**
     * Stores an empty industry as null.
     */
    protected function industryId(): Attribute
    {
        return $this->nullWhenEmpty();
    }

    /**
     * Stores an empty date of birth as null, since an empty text is not a valid date.
     */
    protected function dob(): Attribute
    {
        return $this->dateOrNull();
    }

    /**
     * Stores an empty contact schedule as null, since an empty text is not a valid date.
     */
    protected function scheduleContact(): Attribute
    {
        return $this->dateOrNull();
    }

    private function phoneNumber(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : str_replace([' ', '(', ')', '.', '-', '/', '|'], '', $value),
        );
    }

    private function nullWhenEmpty(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): mixed => $value === '' ? null : $value,
        );
    }

    private function dateOrNull(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): ?string => $value === null || $value === '' ? null : $this->fromDateTime($value),
        );
    }
}
