<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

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
        'last_name',
        'first_name',
        'email',
        'password',
        'role',
        'is_active',
        'must_change_password',
        'initial_password_expires_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'must_change_password' => 'boolean',
        'initial_password_expires_at' => 'datetime',
    ];

    public function managementIndexRoute(): string
    {
        return $this->role === 'appointment' ? 'admin.appointers.index' : 'admin.user-management.index';
    }

    public function customers()
    {
        return $this->hasMany(Customer::class, 'owner_id');
    }

    public function salesCustomers()
    {
        return $this->hasMany(Customer::class, 'sales_owner_id');
    }

    public function activities()
    {
        return $this->hasMany(Activity::class);
    }

    public function dailyCallResults()
    {
        return $this->hasMany(DailyCallResult::class);
    }
}
