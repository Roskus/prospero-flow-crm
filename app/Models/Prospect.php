<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailVerificationStatus;
use App\Traits\HasAddress;
use App\Traits\ResetsVerificationOnChange;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Squire\Models\Country;
use Yajra\Auditable\AuditableWithDeletesTrait;

abstract class Prospect extends Model
{
    use AuditableWithDeletesTrait;
    use HasAddress;
    use HasFactory;
    use ResetsVerificationOnChange;
    use SoftDeletes;

    const string OPEN = 'open';

    const string IN_PROGRESS = 'in_progress';

    const string WAITING_FEEDBACK = 'waiting_feedback';

    const string CONVERTED = 'converted';

    const string CLOSED = 'closed';

    protected const array SORTABLE_COLUMNS = [
        'id', 'name', 'email', 'phone', 'mobile', 'country_id', 'seller_id',
        'status', 'created_at', 'updated_at', 'vat', 'business_name',
    ];

    protected $fillable = [
        'company_id',
        'external_id',
        'name',
        'business_name',
        'dob',
        'vat',
        'phone',
        'phone_verified',
        'extension',
        'phone2',
        'phone2_verified',
        'mobile',
        'mobile_verified',
        'email',
        'email_verified',
        'email2',
        'website',
        'website_verified',
        'source_id',
        'linkedin',
        'facebook',
        'instagram',
        'twitter',
        'youtube',
        'tiktok',
        'notes',
        'seller_id',
        'country_id',
        'province',
        'city',
        'locality',
        'street',
        'address_extra',
        'zipcode',
        'schedule_contact',
        'industry_id',
        'latitude',
        'longitude',
        'opt_in',
        'tags',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'schedule_contact' => 'datetime:Y-m-d H:i',
        'tags' => 'array',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'dob' => 'date:Y-m-d',
        'email_verified' => EmailVerificationStatus::class,
    ];

    protected $hidden = [
        'company_id',
        'deleted_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $with = ['country', 'seller', 'industry', 'company'];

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

    /**
     * The website checker only looks at websites whose flag is null, so a changed website goes back to null.
     *
     * @return array<string, array{string, mixed}>
     */
    protected function verificationFlags(): array
    {
        return [
            'email' => ['email_verified', EmailVerificationStatus::Pending],
            'phone' => ['phone_verified', false],
            'phone2' => ['phone2_verified', false],
            'mobile' => ['mobile_verified', false],
            'website' => ['website_verified', null],
        ];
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

    public function company(): HasOne
    {
        return $this->hasOne(Company::class, 'id', 'company_id');
    }

    public function seller(): HasOne
    {
        return $this->hasOne(User::class, 'id', 'seller_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function source(): HasOne
    {
        return $this->hasOne(Source::class, 'id', 'source_id');
    }

    public function industry(): HasOne
    {
        return $this->hasOne(Industry::class, 'id', 'industry_id');
    }

    public function getAll(): Collection
    {
        return static::all();
    }

    public function getCountByCompany(int $company_id): int
    {
        return static::where('company_id', $company_id)->count();
    }

    public function getLatestByCompany(int $company_id, int $limit = 10)
    {
        return static::where('company_id', $company_id)
            ->orderBy('updated_at', 'DESC')
            ->limit($limit)
            ->get();
    }

    public static function getStatus(): array
    {
        return [
            self::OPEN => 'Open',
            self::IN_PROGRESS => 'In progress',
            self::WAITING_FEEDBACK => 'Waiting for feedback',
            self::CONVERTED => 'Converted',
            self::CLOSED => 'Closed',
        ];
    }

    /**
     * Name or business name containing the text, case insensitive; `%` and `_` are matched literally.
     * An empty text leaves the query unchanged.
     */
    #[Scope]
    protected function search(Builder $query, ?string $text): void
    {
        $text = trim((string) $text);
        if ($text === '') {
            return;
        }

        $pattern = '%'.addcslashes($text, '\\%_').'%';
        $query->where(function (Builder $query) use ($pattern): void {
            $query->whereLike('name', $pattern)->orWhereLike('business_name', $pattern);
        });
    }

    abstract public function messages();

    abstract public function contacts();

    abstract public function getAllByCompanyId(int $company_id, ?string $search, ?array $filters, ?string $order_by): mixed;
}
