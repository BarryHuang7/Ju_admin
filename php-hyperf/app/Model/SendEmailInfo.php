<?php

declare(strict_types=1);

namespace App\Model;

/**
 * @property int $id
 * @property string $email
 * @property string $ip
 * @property \Carbon\Carbon $created_at
 */
class SendEmailInfo extends Model
{
    protected ?string $table = 'send_email_info';

    protected string $primaryKey = 'id';

    public bool $timestamps = false;

    protected array $fillable = [
        'email',
        'ip',
    ];

    protected array $casts = [
        'id' => 'integer',
        'created_at' => 'datetime',
    ];
}
