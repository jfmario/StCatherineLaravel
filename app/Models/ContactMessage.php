<?php

namespace App\Models;

use App\Enums\PhoneContactPreference;
use Carbon\CarbonInterface;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property PhoneContactPreference|null $phone_contact_preference
 * @property string $message
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'phone_contact_preference',
        'message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone_contact_preference' => PhoneContactPreference::class,
        ];
    }

    protected static function newFactory(): ContactMessageFactory
    {
        return ContactMessageFactory::new();
    }
}
