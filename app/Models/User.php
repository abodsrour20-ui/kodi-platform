<?php

namespace App\Models;

use App\Support\SafeLog;
use Database\Factories\UserFactory;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * قناة حضور لا خاصة: Reverb لا يخزن user_id لاتصالات القنوات
     * الخاصة، فكان قطع الاتصال عند الإبطال لا يطابق أي اتصال.
     * الحضور يعبّئ user_id فيجعل terminate فعّالًا، والمصادقة
     * لا تسمح إلا بصاحب القناة نفسه.
     */
    public function receivesBroadcastNotificationsOn(): PresenceChannel
    {
        return new PresenceChannel('App.Models.User.'.$this->id);
    }

    /*
    |--------------------------------------------------------------------------
    | تطبيق 8: Query Scopes للبحث والفلترة والفرز
    |--------------------------------------------------------------------------
    | منطق الفلترة يعيش هنا داخل الموديل لا داخل الـController،
    | فيُعاد استخدامه في الصفحة والتصدير وأي مكان آخر بنفس المعنى.
    */

    /** بحث نصي بكلمة واحدة في الاسم والبريد واسم المستخدم معًا. */
    public function scopeSearchKeyword(Builder $query, string $keyword): Builder
    {
        if ($keyword === '') {
            return $query;
        }

        // نهرب % و _ و \ حتى يُبحث عنها حرفيًا لا كأنماط LIKE،
        // والقيمة تمر كمعامل مربوط فلا حقن SQL.
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return $query->where(fn (Builder $w) => $w
            ->where('name', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('username', 'like', $like));
    }

    /** فلترة حسب الدور (قائمة بيضاء؛ غيرها يُهمَل). */
    public function scopeOfRole(Builder $query, ?string $role): Builder
    {
        return in_array($role, ['parent', 'child'], true)
            ? $query->where('role', $role)
            : $query;
    }

    /** فلترة حسب حالة الحساب: مفعّل/معطّل. */
    public function scopeActiveStatus(Builder $query, ?bool $isActive): Builder
    {
        return $isActive === null ? $query : $query->where('is_active', $isActive);
    }

    /** فلترة نطاق تاريخ التسجيل من/إلى (شامل الطرفين). */
    public function scopeRegisteredBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from !== null, fn (Builder $q) => $q->whereDate('created_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('created_at', '<=', $to));
    }

    /**
     * فرز بقائمة بيضاء صارمة: اسم العمود والاتجاه من خريطة ثابتة
     * هنا، لا من إدخال المستخدم أبدًا. بلا فرز: الترتيب الافتراضي
     * السابق (الدور ثم الاسم) حتى لا يتغير سلوك الصفحة القائم.
     */
    public function scopeSortedBy(Builder $query, ?string $sort): Builder
    {
        $map = [
            'newest' => ['created_at', 'desc'],
            'oldest' => ['created_at', 'asc'],
            'name_asc' => ['name', 'asc'],
            'name_desc' => ['name', 'desc'],
            'id_desc' => ['id', 'desc'],
            'id_asc' => ['id', 'asc'],
        ];

        if (! isset($map[$sort])) {
            return $query->orderBy('role')->orderBy('name')->orderBy('id');
        }

        [$column, $direction] = $map[$sort];

        // id كاسر تعادل ثابت حتى لا تتبدل الصفحات بين طلب وآخر.
        return $query->orderBy($column, $direction)->orderBy('id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class, 'parent_user_id');
    }

    public function childProfile(): HasOne
    {
        return $this->hasOne(Child::class, 'child_user_id');
    }

    /**
     * إبطال كل جلسات المستخدم وتدوير remember_token: عند تعطيل
     * الحساب لا تبقى جلسة مفتوحة ولا كوكي «تذكرني» صالحة تعيده.
     */
    public function revokeSessionsAndRememberToken(bool $terminateReverb = true): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $this->id)->delete();
        }

        if ($terminateReverb) {
            $this->terminateReverbConnections();
        }
    }

    /**
     * قطع اتصالات WebSocket القائمة عند الإبطال: مصادقة القناة
     * تُفحص عند الاشتراك فقط، فبدون القطع يبقى اتصال مفتوح
     * يستقبل إشعارات بعد التعطيل. أفضل جهد: فشله لا يكسر الإبطال.
     */
    public function terminateReverbConnections(): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }
        $config = config('broadcasting.connections.reverb', []);
        if (empty($config['key']) || empty($config['secret']) || empty($config['app_id'])) {
            return;
        }

        try {
            $options = $config['options'] ?? [];
            $scheme = strtolower((string) ($options['scheme'] ?? 'http'));
            $host = (string) ($options['host'] ?? '127.0.0.1');
            $port = (int) ($options['port'] ?? 8080);
            $path = '/apps/'.$config['app_id'].'/users/'.$this->id.'/terminate_connections';
            $params = [
                'auth_key' => $config['key'],
                'auth_timestamp' => (string) time(),
                'auth_version' => '1.0',
            ];
            ksort($params);
            $query = http_build_query($params);
            $signature = hash_hmac('sha256', "POST\n{$path}\n{$query}", (string) $config['secret']);
            $response = Http::timeout(3)->post("{$scheme}://{$host}:{$port}{$path}?{$query}&auth_signature={$signature}");
            if (! $response->successful()) {
                Log::warning('Reverb terminate connections rejected', [
                    'user_id' => $this->id,
                    'status' => $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Reverb terminate connections failed', [
                'user_id' => $this->id,
                ...SafeLog::context($e),
            ]);
        }
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isParent(): bool
    {
        return $this->role === 'parent';
    }

    public function isChild(): bool
    {
        return $this->role === 'child';
    }
}
