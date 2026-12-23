<?php

namespace App\Filters;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * تطبيق 8: فصل منطق البحث والفلترة والفرز عن الـController.
 *
 * الـController يستلم الطلب ويمرّره هنا، وهذه الفئة تنظّف القيم
 * (قوائم بيضاء وتواريخ صالحة وحد طول البحث) ثم تطبّقها عبر
 * Eloquent Query Scopes داخل موديل User. نفس الفلتر يُستخدم في
 * صفحة المستخدمين وفي تصدير CSV حتى لا يختلف معناه بينهما.
 */
class UserFilter
{
    /** قيم الفرز المسموحة فقط؛ أي قيمة أخرى تُهمَل بأمان. */
    public const SORTS = ['newest', 'oldest', 'name_asc', 'name_desc', 'id_desc', 'id_asc'];

    public function __construct(
        public readonly string $search = '',
        public readonly ?string $role = null,
        public readonly ?bool $isActive = null,
        public readonly ?string $dateFrom = null,
        public readonly ?string $dateTo = null,
        public readonly ?string $sort = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        // search[]=x كان يكسر الصفحة؛ نقبل نصًا فقط وبحد 100 حرف.
        $search = is_string($request->input('search'))
            ? mb_substr(trim($request->input('search')), 0, 100)
            : '';

        $role = in_array($request->input('role'), ['parent', 'child'], true)
            ? $request->input('role')
            : null;

        $isActive = in_array($request->input('is_active'), ['0', '1'], true)
            ? (bool) $request->input('is_active')
            : null;

        $dateFrom = self::validDate($request->input('date_from'));
        $dateTo = self::validDate($request->input('date_to'));

        // نطاق معكوس (من بعد إلى) يُصحَّح بالتبديل بدل نتيجة فارغة مربكة.
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $sort = in_array($request->input('sort'), self::SORTS, true)
            ? $request->input('sort')
            : null;

        return new self($search, $role, $isActive, $dateFrom, $dateTo, $sort);
    }

    /** تاريخ بصيغة Y-m-d صالح فعليًا، وإلا null (يُهمَل لا يكسر الصفحة). */
    private static function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * تطبيق الفلاتر على الاستعلام عبر Scopes الموديل.
     * الفرز اختياري: التصدير يبقي ترتيبه الثابت، والصفحة تفرز عند الطلب.
     */
    public function apply(Builder $query, bool $withSort = true): Builder
    {
        return $query
            ->whereIn('role', ['parent', 'child'])
            ->searchKeyword($this->search)
            ->ofRole($this->role)
            ->activeStatus($this->isActive)
            ->registeredBetween($this->dateFrom, $this->dateTo)
            ->when($withSort, fn (Builder $q) => $q->sortedBy($this->sort));
    }

    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->role !== null || $this->isActive !== null
            || $this->dateFrom !== null || $this->dateTo !== null;
    }

    /** استعلام جاهز من الصفر لمن يحتاجه (التصدير). */
    public function query(bool $withSort = false): Builder
    {
        return $this->apply(User::query(), $withSort);
    }
}
