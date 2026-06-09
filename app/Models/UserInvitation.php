<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserInvitation extends Model
{
    use HasFactory;

    protected $fillable = [
        'created_by_id',
        'user_id',
        'name',
        'email',
        'phone',
        'address',
        'birth_date',
        'role',
        'verification_code_hash',
        'verification_code_sent_at',
        'verification_code_expires_at',
        'verified_at',
        'completed_at',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'verification_code_sent_at' => 'datetime',
        'verification_code_expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'completed_at' => 'datetime',
        'role' => UserRole::class,
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}