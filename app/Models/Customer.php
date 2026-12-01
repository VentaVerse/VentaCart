<?php

namespace App\Models;

use App\Support\Customers\Models\Customer as BaseCustomer;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;

/**
 * A store customer: the shared customer columns, plus the store's own (store, password,
 * newsletter, the id it had in an imported store) and the storefront sign-in.
 */
class Customer extends BaseCustomer implements AuthenticatableContract, AuthorizableContract, CanResetPasswordContract
{
    use Authenticatable, Authorizable, CanResetPassword, MustVerifyEmail;
    use Notifiable;

    protected static function booted(): void
    {
        // A customer belongs to the store this install serves unless told otherwise.
        static::creating(function (self $customer): void {
            $customer->store_id ??= (int) config('app.store_id', 1);
        });

        // A cart is not tied to its customer by a cascading key, so its rows go here.
        static::deleting(function (self $customer): void {
            $carts = Cart::query()->where('customer_id', $customer->getKey())->pluck('id');
            if ($carts->isNotEmpty()) {
                CartItem::query()->whereIn('cart_id', $carts)->delete();
                Cart::query()->whereKey($carts)->delete();
            }
        });
    }

    /**
     * Send the password reset notification to the customer route (not admin).
     */
    public function sendPasswordResetNotification($token): void
    {
        $url = route('customer.password.reset', [
            'token' => $token,
            'email' => $this->getEmailForPasswordReset(),
        ]);

        $sent = \App\Services\TemplateMailService::send('password_reset', $this->email, [
            'customer_name' => $this->first_name . ' ' . $this->last_name,
            'reset_url' => $url,
            'store_name' => config('app.name'),
        ]);

        // Fallback to Laravel notification if template is disabled or missing
        if (!$sent) {
            $this->notify(new class($url) extends Notification {
                public function __construct(private string $url) {}

                public function via($notifiable): array
                {
                    return ['mail'];
                }

                public function toMail($notifiable): \Illuminate\Notifications\Messages\MailMessage
                {
                    return (new \Illuminate\Notifications\Messages\MailMessage)
                        ->subject('Reset Your Password')
                        ->greeting('Hello ' . $notifiable->first_name . '!')
                        ->line('You are receiving this email because a password reset was requested for your account.')
                        ->action('Reset Password', $this->url)
                        ->line('This link will expire in 60 minutes.')
                        ->line('If you did not request a password reset, no further action is required.');
                }
            });
        }
    }

    protected $fillable = [
        'store_id', 'customer_group_id', 'first_name', 'last_name',
        'email', 'telephone', 'password', 'enabled', 'newsletter', 'legacy_oc_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'newsletter' => 'boolean',
            'password' => 'hashed',
        ]);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function cart(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Cart::class)->latest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CustomerActivity::class)->orderByDesc('created_at');
    }

    public function defaultAddress()
    {
        return $this->addresses()->where('is_default', true)->first();
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }
}
