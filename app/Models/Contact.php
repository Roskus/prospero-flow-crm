<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailVerificationStatus;
use App\Traits\HasAddress;
use App\Traits\ResetsVerificationOnChange;
use App\Traits\VCard;
use App\ValueObjects\LinkedinProfileUrl;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OpenApi\Attributes as OAT;

#[OAT\Schema(
    schema: 'Contact',
    required: ['first_name'],
    properties: [
        new OAT\Property(property: 'id', description: 'Contact ID', type: 'integer', example: 1),
        new OAT\Property(property: 'first_name', description: 'First name of the contact', type: 'string', example: 'John'),
        new OAT\Property(property: 'last_name', description: 'Last name of the contact', type: 'string', example: 'Smith'),
        new OAT\Property(property: 'phone', description: 'Phone of the contact', type: 'string', example: '3400000000'),
        new OAT\Property(property: 'extension', description: 'Extension of the contact', type: 'string'),
        new OAT\Property(property: 'email', description: 'Email of the contact', type: 'string', format: 'email', example: 'john.smith@gmail.com'),
        new OAT\Property(property: 'linkedin', description: 'LinkedIn profile of the contact', type: 'string', example: 'https://linkedin.com/john.smith'),
        new OAT\Property(property: 'twitter', description: 'Twitter / X profile of the contact', type: 'string', example: 'https://x.com/john.smith'),
        new OAT\Property(property: 'notes', description: 'Notes about the contact', type: 'string', example: 'Test comment'),
    ],
    type: 'object',
    allOf: [new OAT\Schema(ref: '#/components/schemas/Address')],
)]
class Contact extends Model
{
    use HasAddress;
    use HasFactory;
    use ResetsVerificationOnChange;
    use SoftDeletes;
    use VCard;

    protected $table = 'contact';

    protected $fillable = [
        'first_name',
        'last_name',
        'phone',
        'extension',
        'email',
        'likedin',
        'twitter',
        'country_id',
        'province',
        'city',
        'locality',
        'street',
        'address_extra',
        'zipcode',
        'latitude',
        'longitude',
        'notes',
    ];

    protected $hidden = [
        'company_id',
        'deleted_at',
    ];

    protected $casts = [
        'updated_at' => 'date',
        'email_verified' => EmailVerificationStatus::class,
    ];

    /**
     * Contacts whose LinkedIn URL points to the profile, however the stored URL is written,
     * with the profile name decoded (`martín`) or percent-encoded (`mart%C3%ADn`).
     */
    #[Scope]
    protected function linkedinProfile(Builder $query, LinkedinProfileUrl $profile): void
    {
        $paths = array_unique([$profile->path, $profile->encodedPath()]);
        $query->where(function (Builder $query) use ($paths): void {
            foreach ($paths as $path) {
                $path = addcslashes($path, '\\%_');
                $query->orWhereLike('linkedin', '%'.$path)
                    ->orWhereLike('linkedin', '%'.$path.'/%')
                    ->orWhereLike('linkedin', '%'.$path.'?%')
                    ->orWhereLike('linkedin', '%'.$path.'#%');
            }
        });
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    protected function verificationFlags(): array
    {
        return [
            'email' => ['email_verified', EmailVerificationStatus::Pending],
            'phone' => ['phone_verified', false],
            'mobile' => ['mobile_verified', false],
        ];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
