<?php

declare(strict_types=1);

namespace App\Model;

/**
 * @property int $member_id
 * @property string $member_name
 * @property string $password
 * @property string $points
 * @property int $version
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Member extends Model
{
    protected ?string $table = 'member';

    protected string $primaryKey = 'member_id';

    protected array $fillable = [
        'member_name',
        'password',
        'is_admin',
        'points',
    ];

    protected array $hidden = [
        'password',
        'version',
    ];

    protected array $casts = [
        'id' => 'integer',
        'points' => 'decimal:2',
        'version' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
