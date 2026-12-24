<?php

namespace App\Models;

use App\Enums\Role;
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
    public function post() {
        return $this->hasMany(Post::class, 'user_id', 'id');
    }

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'personal_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'personal_id' => 'encrypted',
    ];

    /**
     * 是否為幹部（與 checkRole middleware 的條件相同）
     */
    public function isOfficer(): bool
    {
        return (int) $this->role > Role::MEMBER->value;
    }

    public function isValidIdentifiers(array $studentIds): bool
    {
        return in_array($this->student_id, $studentIds);
    }
}
