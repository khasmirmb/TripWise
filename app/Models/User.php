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
        'firstname',
        'middlename',
        'lastname',
        'email',
        'password',
    ]; // not `type`: a role is only ever set on purpose, by AdminUserController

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
        'password' => 'hashed',
    ];
    
    /** What a role may be allowed to do. Each key is also a Gate, a `can:` route middleware and a sidebar entry. */
    const ABILITIES = [
        'bookings' => 'Create, open and change bookings',
        'payments' => 'See revenue and the payment ledger',
        'collect' => 'Take money at the counter',
        'refunds' => 'Correct recorded payments and record refunds',
        'scan' => 'Scan tickets and board passengers',
        'cargo' => 'See and check in vehicles and cargo',
        'schedules' => 'See schedules and seat plans',
        'sailings' => 'Add, change and cancel schedules',
        'fleet' => 'Manage ferries, decks, fares and ports',
        'passengers' => 'See passenger records',
        'contacts' => 'See contact persons',
        'messages' => 'Read and delete customer messages',
        'users' => 'Manage accounts and roles',
        'settings' => 'Change fees, rates and site settings',
    ];

    /** The jobs in a ferry terminal, keyed by users.type. An administrator may do everything. */
    const ROLES = [
        1 => ['key' => 'admin', 'label' => 'Administrator', 'about' => 'Runs the whole system', 'can' => []],
        0 => ['key' => 'supervisor', 'label' => 'Terminal supervisor', 'about' => 'Oversees the counter, the gate and the cargo deck, and corrects payments', 'can' => ['bookings', 'payments', 'collect', 'refunds', 'scan', 'cargo', 'schedules', 'passengers', 'contacts']],
        2 => ['key' => 'ticketing', 'label' => 'Ticketing agent', 'about' => 'Sells tickets and takes money at the counter', 'can' => ['bookings', 'collect', 'schedules', 'passengers', 'contacts']],
        3 => ['key' => 'boarding', 'label' => 'Boarding officer', 'about' => 'Checks tickets and passengers at the gate', 'can' => ['scan', 'schedules', 'passengers']],
        4 => ['key' => 'cargo', 'label' => 'Cargo officer', 'about' => 'Loads vehicles and cargo onto the deck', 'can' => ['cargo', 'schedules']],
        5 => ['key' => 'operations', 'label' => 'Fleet operations manager', 'about' => 'Plans sailings, vessels, decks and fares', 'can' => ['schedules', 'sailings', 'fleet', 'cargo', 'passengers']],
        6 => ['key' => 'finance', 'label' => 'Finance officer', 'about' => 'Follows revenue, corrects payments and records refunds', 'can' => ['payments', 'refunds', 'contacts']],
        7 => ['key' => 'support', 'label' => 'Customer service', 'about' => 'Answers messages and helps with bookings', 'can' => ['messages', 'bookings', 'schedules', 'passengers', 'contacts']],
    ];

    /** The role entry above, or null for a value that is not a role. */
    public function role(): ?array
    {
        return self::ROLES[$this->attributes['type'] ?? ''] ?? null;
    }

    public function may(string $ability): bool
    {
        $role = $this->role();

        return $role !== null && ($role['key'] === 'admin' || in_array($ability, $role['can'], true));
    }
}
