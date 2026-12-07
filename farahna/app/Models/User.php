<?php

namespace App\Models;

use App\Services\NotificationPreferences;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'phone', 'password', 'role', 'locale', 'avatar_url', 'status', 'auth_version', 'capabilities', 'notification_preferences'];

    protected $hidden = [
        'password',
        'remember_token',
        'auth_version',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
            'auth_version' => 'integer',
            'capabilities' => 'array',
            'notification_preferences' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if ($user->notification_preferences === null) {
                $user->notification_preferences = app(NotificationPreferences::class)->defaults();
            }
        });
    }

    /** @return array{email: bool, whatsapp: bool, sms: bool} */
    public function resolvedNotificationPreferences(): array
    {
        return app(NotificationPreferences::class)->for($this);
    }

    public function vendors()
    {
        return $this->hasMany(Vendor::class);
    }

    public function inquiries()
    {
        return $this->hasMany(Inquiry::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    public function hasCapability(string $capability): bool
    {
        return $this->role === 'admin' || in_array($capability, $this->capabilities ?? [], true);
    }

    public function hasVerifiedIdentity(): bool
    {
        return $this->email_verified_at !== null || $this->phone_verified_at !== null;
    }
}
