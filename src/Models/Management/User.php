<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $username
 * @property-read AdminUser|null $adminUser
 * @property int $id
 * @property int $user_type
 * @property string $password
 * @property string $subject
 * @property bool $status
 * @property string $nickname
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, LogsActivity, Notifiable;

    protected $table = 'users';

    /** @return class-string<self> */
    public static function panelClass(): string
    {
        $class = config('laravel-vben-multi-admin.user_model', self::class);
        if (! is_a($class, self::class, true)) {
            throw new \LogicException('Invalid panel user model');
        }

        return $class;
    }

    protected $hidden = ['password', 'remember_token', 'login_white_ip', 'last_login_ip'];

    protected $fillable = ['nickname', 'avatar'];

    public const AUDIT_FIELDS = ['username', 'nickname', 'status', 'login_white_ip'];

    public function activityConfig(): array
    {
        return ['fields' => ['username', 'nickname' => 'label', 'status' => 'active', 'login_white_ip' => 'login_ip_rules'], 'sensitive' => ['login_white_ip']];
    }

    protected function casts(): array
    {
        return ['user_type' => 'integer', 'password' => 'hashed', 'status' => 'boolean', 'email_verified_at' => 'datetime', 'login_white_ip' => 'array', 'last_login_at' => 'datetime', 'password_changed_at' => 'datetime'];
    }

    public function adminUser(): HasOne
    {
        return $this->hasOne(AdminUser::class);
    }

    public function getActiveAttribute(): bool
    {
        return $this->status;
    }

    public function getLabelAttribute(): string
    {
        return $this->nickname;
    }

    public function getProtectedAttribute(): bool
    {
        return in_array($this->id, [1, 2], true);
    }
}
