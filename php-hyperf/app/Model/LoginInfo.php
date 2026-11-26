<?php

declare(strict_types=1);

namespace App\Model;

/**
 * @property int $id
 * @property int $member_id
 * @property string $member_name
 * @property string $ip
 * @property \Carbon\Carbon $date
 * @property \Carbon\Carbon $created_at
 */
class LoginInfo extends Model
{
    protected ?string $table = 'login_info';

    protected string $primaryKey = 'id';

    public bool $timestamps = false;

    protected array $fillable = [
        'member_id',
        'member_name',
        'ip',
        'date',
    ];

    protected array $casts = [
        'id' => 'integer',
        'member_id' => 'integer',
        'date' => 'datetime',
        'created_at' => 'datetime',
    ];
}
