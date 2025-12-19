<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'gmail',
        'password',
        'token',
        'otp',
        'email_verified',
        'verification_token',
        'verification_expiry',
        'profile_image',
        'role',
        'seller_status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'otp',
        'verification_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_verified' => 'boolean',
        'verification_expiry' => 'datetime',
    ];

    /**
     * Hash the password when setting it
     */
    public function setPasswordAttribute($password)
    {
        $this->attributes['password'] = Hash::make($password);
    }

    /**
     * Check if the provided password matches the user's password
     */
    public function checkPassword($password)
    {
        return Hash::check($password, $this->password);
    }

    /**
     * Generate and set verification token
     */
    public function generateVerificationToken()
    {
        $token = bin2hex(random_bytes(32));
        $this->verification_token = $token;
        $this->verification_expiry = now()->addHours(24);
        return $token;
    }

    /**
     * Mark email as verified
     */
    public function markEmailAsVerified()
    {
        $this->email_verified = true;
        $this->verification_token = null;
        $this->verification_expiry = null;
        $this->email_verified_at = now();
    }

    /**
     * Generate OTP for password reset
     */
    public function generateOTP()
    {
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->otp = $otp;
        return $otp;
    }

    /**
     * Clear OTP
     */
    public function clearOTP()
    {
        $this->otp = null;
    }

    /**
     * Get vegetables created by this user
     */
    public function vegetables()
    {
        return $this->hasMany(Vegetable::class, 'created_by');
    }

    /**
     * Get cart items for this user
     */
    public function cartItems()
    {
        return $this->hasMany(Cart::class);
    }

    /**
     * Get orders placed by this user (as customer)
     */
    public function orders()
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    /**
     * Get order items for products sold by this user (as seller)
     */
    public function soldOrderItems()
    {
        return $this->hasMany(OrderItem::class, 'seller_id');
    }

    /**
     * Validation rules for user registration
     */
    public static function validationRules()
    {
        return [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:users,username|regex:/^[a-zA-Z0-9_]+$/',
            'email' => 'required|email|unique:users,email',
            'gmail' => 'required|email',
            'password' => 'required|string|min:6',
            'role' => 'nullable|in:customer,seller,admin',
        ];
    }

    /**
     * Find user by verification token
     */
    public static function findByVerificationToken($token)
    {
        return self::where('verification_token', $token)
                   ->where('verification_expiry', '>', now())
                   ->first();
    }

    /**
     * Check if user is a customer
     */
    public function isCustomer()
    {
        return $this->role === 'customer';
    }

    /**
     * Check if user is a seller
     */
    public function isSeller()
    {
        return $this->role === 'seller';
    }

    /**
     * Check if user is an admin
     */
    public function isAdmin()
    {
        return $this->role === 'admin';
    }

    /**
     * Check if seller is approved
     */
    public function isSellerApproved()
    {
        return $this->isSeller() && $this->seller_status === 'approved';
    }
}
