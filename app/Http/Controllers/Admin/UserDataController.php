<?php

namespace App\Http\Controllers\Admin;

use App\Filters\UserFilter;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\UsersImportedNotification;
use App\Rules\MaxPasswordBytes;
use App\Rules\SafeDisplayText;
use App\Services\SafeNotifier;
use App\Support\KodiText;
use App\Support\SafeBackRedirect;
use App\Support\SafeLog;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UserDataController extends Controller
{
    /** أقصى عدد صفوف بيانات في ملف استيراد واحد. */
    private const MAX_IMPORT_ROWS = 1000;

    /** أقصى عدد أعمدة/خلايا في الصف الواحد (المطلوب 3 فقط). */
    private const MAX_IMPORT_COLUMNS = 50;

    /** أقصى طول لخلية واحدة (أطول حقل مشروع 255 حرفًا). */
    private const MAX_CELL_LENGTH = 1000;

    /** أقصى عناصر workbook/rels (أوراق/علاقات) تُحلَّل؛ كسقف عناصر zip. */
    private const MAX_WORKBOOK_ELEMENTS = 100;

    /** تصدير المستخدمين CSV مع نفس فلاتر صفحة الإدارة. */
    public function export(Request $request): StreamedResponse
    {
        // أعمدة مصدَّرة فقط (لا password ولا remember_token تُحمَّل أصلًا)
        // وبث كسول على دفعات: الجدول الكبير لا يُحمَّل كله في الذاكرة.
        $query = $this->filtered($request)
            ->select(['id', 'name', 'email', 'username', 'role', 'is_active', 'created_at'])
            ->orderBy('role')->orderBy('name')->orderBy('id');
        Log::channel('audit')->info('Users exported to CSV', ['admin_id' => $request->user()->id, 'count' => (clone $query)->count(),
            'role' => in_array($request->input('role'), ['parent', 'child'], true) ? $request->input('role') : null,
            'is_active' => in_array($request->input('is_active'), ['0', '1'], true) ? $request->input('is_active') : null]);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM لفتح العربية صح في Excel
            fputcsv($out, ['id', 'name', 'email', 'username', 'role', 'is_active', 'created_at']);
            foreach ($query->lazy(500) as $u) {
                fputcsv($out, [$u->id, self::csvSafe($u->name), self::csvSafe($u->email),
                    self::csvSafe($u->username), self::csvSafe($u->role),
                    $u->is_active ? 1 : 0, $u->created_at?->toDateTimeString()]);
            }
            fclose($out);
        }, 'kodi-users-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * تعقيم حقن صيغ CSV: خلية تبدأ بـ = أو + أو - أو @ (أو مسافة قبلها)
     * قد تنفَّذ صيغة في Excel؛ نسبقها بفاصلة علوية فتُعرض نصًا.
     */
    public static function csvSafe(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        // فاصل ; أو | أو Tab داخل الخلية قد يفصلها Excel (حسب
        // إعدادات اللغة) إلى خلية صيغة حية؛ نعقّم ما بعد الفاصل.
        $value = preg_replace('/([;|\t])(\s*)([=+@\-])/', "$1$2'$3", $value);
        if (preg_match('/^[\s\t\r\x{FEFF}\x{00A0}\x{2000}-\x{200B}\x{202F}\x{205F}\x{3000}]*[=+\-@|%]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    /** استيراد أولياء أمور من CSV/Excel: تحقق لكل سطر وتخطي الخاطئ والمكرر. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,xlsx'],
        ], [
            'file.extensions' => 'صيغة الملف غير مدعومة؛ ارفع ملف CSV أو Excel بصيغة xlsx فقط.',
            'file.max' => 'حجم الملف أكبر من 2 ميغابايت.',
        ]);

        try {
            $rows = $this->readRows($request->file('file'));
        } catch (InvalidArgumentException $e) {
            // رسالة عربية محددة لسبب الرفض (عناوين/فراغ/حدود/صيغة).
            return SafeBackRedirect::response($request, route('admin.users.index'))->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('Users import file unreadable', ['admin_id' => $request->user()->id, ...SafeLog::context($e)]);

            return SafeBackRedirect::response($request, route('admin.users.index'))->withErrors(['file' => 'تعذر قراءة الملف، تأكد من صيغته CSV أو Excel.']);
        }

        // تجزئة bcrypt لكل صف: ملف كبير (حتى 1000 صف) يحتاج دقائق،
        // ومهلة PHP الافتراضية كانت تقطعه في المنتصف بصفحة خطأ
        // واستيراد جزئي. نرفع المهلة لهذا الطلب وحده.
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }

        $imported = 0;
        $skipped = 0;
        $seen = [];

        // فحص البريد المسجل مسبقًا باستعلامات مجمعة (whereIn على
        // دفعات) بدل exists لكل صف: ملف 1000 صف كان 1000 استعلام.
        $candidateEmails = collect($rows)
            ->map(fn ($row) => mb_strtolower(trim((string) ($row['email'] ?? ''))))
            ->filter()
            ->unique()
            ->values();
        $existingEmails = [];
        foreach ($candidateEmails->chunk(500) as $chunk) {
            foreach (User::whereIn('email', $chunk)->pluck('email') as $email) {
                $existingEmails[mb_strtolower((string) $email)] = true;
            }
        }

        $pending = [];
        foreach ($rows as $i => $row) {
            $line = $row['_line'] ?? $i + 2; // رقم السطر الأصلي في الملف
            $data = ['name' => trim((string) ($row['name'] ?? '')),
                'email' => mb_strtolower(trim((string) ($row['email'] ?? ''))),
                // كلمة المرور تُقصّ مسافاتها الطرفية (شائعة عند النسخ من Excel).
                'password' => trim((string) ($row['password'] ?? ''))];
            $v = Validator::make($data, [
                'name' => ['required', 'string', 'max:255', new SafeDisplayText],
                'email' => ['required', 'email', 'max:255', new SafeDisplayText],
                'password' => ['required', 'string', \Illuminate\Validation\Rules\Password::defaults(), 'max:72', new MaxPasswordBytes],
            ], [
                'password.min' => 'كلمة المرور أقصر من 10 أحرف.',
                'password.max' => 'كلمة المرور أطول من 72 حرفًا.',
            ]);
            $errors = $v->errors()->all();
            if (isset($seen[$data['email']])) {
                $errors[] = 'بريد مكرر داخل الملف';
            }
            if ($data['email'] && isset($existingEmails[$data['email']])) {
                $errors[] = 'بريد مسجل مسبقًا';
            }
            if ($errors) {
                $skipped++;
                Log::warning('Users import row skipped', ['admin_id' => $request->user()->id,
                    'line' => $line, 'email' => SafeLog::text($data['email']), 'errors' => $errors]); // بلا كلمة المرور أبدًا

                continue;
            }
            $seen[$data['email']] = true;
            // التجزئة bcrypt بكلفتها الأمنية الكاملة كما هي (لا إضعاف
            // لتسريع الاستيراد)؛ التوفير من الاستعلامات والإدخال المجمع.
            $pending[] = [
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'parent',
                'is_active' => true,
                // كلمة من ملف المدير: مؤقتة ويجب تغييرها عند أول دخول.
                'must_change_password' => true,
                'created_at' => now(),
                'updated_at' => now(),
                '_line' => $line,
            ];
        }

        // إدخال مجمع على دفعات بدل save لكل صف. لا حاجة لمعرّفات
        // الصفوف هنا (لا علاقات تُبنى عليها)، فالإدخال المباشر آمن؛
        // وعند تعارض نادر (سباق تسجيل بنفس البريد) نرجع لصف صف
        // داخل الدفعة نفسها حتى لا يضيع باقيها.
        foreach (array_chunk($pending, 100) as $chunk) {
            $rowsToInsert = array_map(function (array $row) {
                unset($row['_line']);

                return $row;
            }, $chunk);
            try {
                User::query()->insert($rowsToInsert);
                $imported += count($chunk);
            } catch (QueryException) {
                foreach ($chunk as $row) {
                    $line = $row['_line'];
                    unset($row['_line']);
                    try {
                        User::query()->insert($row);
                        $imported++;
                    } catch (QueryException) {
                        $skipped++;
                        Log::warning('Users import row skipped', ['admin_id' => $request->user()->id,
                            'line' => $line, 'email' => SafeLog::text($row['email']), 'errors' => ['تعارض في قاعدة البيانات']]);
                    }
                }
            }
        }
        Log::channel('audit')->info('Users import finished', ['admin_id' => $request->user()->id,
            'imported' => $imported, 'skipped' => $skipped]);
        // فشل البث/الإشعار لا يكسر استيرادًا نجح أصلًا.
        SafeNotifier::notify($request->user(), new UsersImportedNotification($imported, $skipped), 'users-import');

        return SafeBackRedirect::response($request, route('admin.users.index'))
            ->with($imported > 0 ? 'success' : 'error', KodiText::importSummary($imported, $skipped).' (التفاصيل في السجلات).');
    }

    private function filtered(Request $request)
    {
        // تطبيق 8: نفس UserFilter الخاص بصفحة المستخدمين (بحث ودور
        // وحالة ونطاق تاريخ) حتى يصدّر الزر ما تراه العين بالضبط،
        // وبلا فرز الصفحة لأن التصدير له ترتيبه الثابت أدناه.
        return UserFilter::fromRequest($request)->query(withSort: false);
    }

    /**
     * قراءة CSV أو XLSX وتحويلها لأسطر بمفاتيح العناوين، مع رفض صريح
     * برسالة عربية لأي ملف فارغ/عناوين خاطئة أو مكررة/تجاوز حدود —
     * لا نجاح صامت 0/0 أبدًا.
     *
     * @throws InvalidArgumentException برسالة عربية جاهزة للعرض
     */
    private function readRows($file): array
    {
        $ext = mb_strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        $head = (string) file_get_contents($path, false, null, 0, 4);
        $isZip = str_starts_with($head, "PK\x03\x04");

        // الامتداد من العميل لا يُوثق به: المحتوى يجب أن يطابقه.
        if ($ext === 'xlsx' && ! $isZip) {
            throw new InvalidArgumentException('الملف المرفوع ليس ملف Excel صالحًا رغم امتداده؛ أعد حفظه بصيغة xlsx.');
        }
        if ($ext === 'csv' && $isZip) {
            throw new InvalidArgumentException('الملف المرفوع ملف مضغوط/Excel متنكر بامتداد CSV؛ ارفعه بامتداده الصحيح xlsx.');
        }

        $grid = $ext === 'xlsx' ? $this->readXlsx($path) : $this->readCsv($path);

        // حدود خلايا الصف وطول الخلية قبل إسقاط الأسطر الفارغة:
        // صف فارغ بآلاف الأعمدة كان يُسقَط أولًا فيتجاوز حد الأعمدة.
        foreach ($grid as $cells) {
            if (count($cells) > self::MAX_IMPORT_COLUMNS) {
                throw new InvalidArgumentException('الملف يحتوي أعمدة أكثر من المسموح ('.self::MAX_IMPORT_COLUMNS.')؛ العناوين المطلوبة فقط: name, email, password.');
            }
            foreach ($cells as $cell) {
                if (strlen((string) $cell) > self::MAX_CELL_LENGTH) {
                    throw new InvalidArgumentException('الملف يحتوي خلية أطول من المسموح ('.self::MAX_CELL_LENGTH.' حرف)؛ راجع بيانات الملف ثم ارفعه.');
                }
            }
        }

        // إسقاط الأسطر الفارغة تمامًا من أي موضع (بعد فحص الحدود
        // أعلاه) مع الاحتفاظ برقم السطر الأصلي للسجلات.
        $grid = array_filter($grid, fn ($cells) => is_array($cells)
            && array_filter($cells, fn ($c) => trim(str_replace("\xEF\xBB\xBF", '', (string) $c)) !== '') !== []);

        if ($grid === []) {
            throw new InvalidArgumentException('الملف فارغ؛ يجب أن يحتوي على سطر عناوين (name, email, password) وصف بيانات واحد على الأقل.');
        }

        $headerLine = array_key_first($grid);
        $headerCells = $grid[$headerLine];
        unset($grid[$headerLine]);
        $headers = array_map(
            fn ($h) => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))),
            $headerCells,
        );
        // إسقاط أعمدة فارغة ذيلية (فاصلة زائدة في نهاية سطر العناوين).
        while ($headers !== [] && end($headers) === '') {
            array_pop($headers);
        }

        if (count($headers) !== count(array_unique($headers))) {
            throw new InvalidArgumentException('يوجد عنوان مكرر في سطر العناوين؛ العناوين المطلوبة مرة واحدة لكل منها: name, email, password.');
        }
        $required = ['name', 'email', 'password'];
        $missing = array_diff($required, $headers);
        if ($missing !== []) {
            throw new InvalidArgumentException('عناوين الملف غير صحيحة؛ ينقصها: '.implode(', ', $missing).'. العناوين المطلوبة بالضبط: name, email, password.');
        }
        $unknown = array_diff($headers, $required);
        if ($unknown !== []) {
            throw new InvalidArgumentException('عناوين الملف غير صحيحة؛ توجد عناوين غير معروفة: '.implode(', ', $unknown).'. العناوين المطلوبة بالضبط: name, email, password.');
        }

        if ($grid === []) {
            throw new InvalidArgumentException('لا توجد صفوف بيانات بعد سطر العناوين؛ أضف صفًا واحدًا على الأقل ثم ارفع الملف.');
        }
        if (count($grid) > self::MAX_IMPORT_ROWS) {
            throw new InvalidArgumentException('عدد صفوف الملف أكبر من الحد المسموح ('.self::MAX_IMPORT_ROWS.' صف)؛ قسّم الملف إلى دفعات أصغر.');
        }

        $rows = [];
        foreach ($grid as $gridIndex => $cells) {
            $row = ['_line' => $gridIndex + 1];
            foreach ($headers as $j => $h) {
                $row[$h] = $cells[$j] ?? '';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (str_contains($content, "\0")) {
            throw new InvalidArgumentException('الملف ليس ملف CSV نصيًا صالحًا.');
        }
        // ملفات Excel العربية القديمة قد تكون Windows-1256 لا UTF-8.
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1256');
        }

        // كشف الفاصل من سطر العناوين: فاصلة أو فاصلة منقوطة (Excel
        // الأوروبي/العربي) أو Tab — الأكثر ظهورًا خارج علامات التنصيص.
        $firstLine = '';
        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            // سطر BOM وحده أو فواصل ومسافات فقط ليس سطر عناوين:
            // كشف الفاصل منه كان يختار فاصلة خاطئة لملف ; صالح.
            $meaningful = preg_replace('/[\s,;\t"]+/', '', preg_replace('/^\xEF\xBB\xBF/', '', $line));
            if ($meaningful !== '') {
                $firstLine = $line;
                break;
            }
        }
        $delimiter = ',';
        $best = -1;
        foreach ([',', ';', "\t"] as $candidate) {
            $count = substr_count(preg_replace('/"[^"]*"/', '', $firstLine), $candidate);
            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        // أسطر فارغة ذيلية لا تُحتسب صفوفًا عند حد الاستيراد.
        $content = rtrim($content, " \t\r\n");

        // رفض مبكر قبل fgetcsv: سطر واحد بملايين الفواصل كان يبني
        // مصفوفة خلايا ضخمة في الذاكرة قبل أي فحص أعمدة.
        $this->assertCsvShape($content, $delimiter);

        $rows = [];
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);
        $physicalLine = 1;
        while (true) {
            $start = ftell($fh);
            $cells = fgetcsv($fh, 0, $delimiter);
            if ($cells === false) {
                break;
            }
            if (count($rows) > self::MAX_IMPORT_ROWS + 10000) {
                fclose($fh);
                throw new InvalidArgumentException('عدد صفوف الملف أكبر من الحد المسموح ('.self::MAX_IMPORT_ROWS.' صف)؛ قسّم الملف إلى دفعات أصغر.');
            }
            // حقل مقتبس قد يحتوي أسطرًا: رقم السطر الفيزيائي
            // يزيد بعدد فواصل الأسطر في السجل الخام.
            $rows[$physicalLine - 1] = $cells;
            $segment = substr($content, (int) $start, (int) ftell($fh) - (int) $start);
            $physicalLine += max(1, substr_count((string) $segment, "\n"));
        }
        fclose($fh);

        return $rows;
    }

    /**
     * مسح خفيف لمحتوى CSV قبل التحليل: عدّ الفواصل خارج علامات
     * التنصيص لكل سجل وعدد الأسجل، ورفض ما يتجاوز الحدود قبل أن
     * يبني fgetcsv مصفوفات ضخمة. الفواصل داخل حقل مقتبس لا تُحتسب.
     */
    private function assertCsvShape(string $content, string $delimiter): void
    {
        $inQuotes = false;
        $fieldStart = true;
        $delimiters = 0;
        $records = 1;
        $length = strlen($content);

        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];

            if ($inQuotes) {
                if ($char === '"') {
                    if (($content[$i + 1] ?? '') === '"') {
                        $i++; // علامة تنصيص مهربّة داخل الحقل
                    } else {
                        $inQuotes = false;
                    }
                }

                continue;
            }

            if ($char === '"' && $fieldStart) {
                $inQuotes = true;
                $fieldStart = false;
            } elseif ($char === $delimiter) {
                // 50 عمودًا = 49 فاصلة؛ الفاصلة الخمسون تعني عمودًا زائدًا.
                if (++$delimiters >= self::MAX_IMPORT_COLUMNS) {
                    throw new InvalidArgumentException('الملف يحتوي أعمدة أكثر من المسموح ('.self::MAX_IMPORT_COLUMNS.')؛ العناوين المطلوبة فقط: name, email, password.');
                }
                $fieldStart = true;
            } elseif ($char === "\n") {
                if (++$records > self::MAX_IMPORT_ROWS + 10000) {
                    throw new InvalidArgumentException('عدد صفوف الملف أكبر من الحد المسموح ('.self::MAX_IMPORT_ROWS.' صف)؛ قسّم الملف إلى دفعات أصغر.');
                }
                $delimiters = 0;
                $fieldStart = true;
            } elseif ($char !== "\r" && $char !== ' ' && $char !== "\t") {
                $fieldStart = false;
            }
        }
    }

    private function readXlsx(string $path): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('تعذر فتح ملف Excel؛ تأكد أنه ملف xlsx سليم.');
        }

        // حدود ضد zip bomb: عدد العناصر والحجم بعد فك الضغط.
        if ($zip->numFiles > 100) {
            $zip->close();
            throw new InvalidArgumentException('ملف Excel يحتوي عناصر أكثر من المسموح؛ أعد حفظه من Excel ثم ارفعه.');
        }
        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $totalUncompressed += (int) ($stat['size'] ?? 0);
            if ((int) ($stat['size'] ?? 0) > 5 * 1024 * 1024 || $totalUncompressed > 10 * 1024 * 1024) {
                $zip->close();
                throw new InvalidArgumentException('حجم محتوى ملف Excel بعد فك الضغط أكبر من المسموح؛ قلّل عدد الصفوف ثم ارفعه.');
            }
        }

        $shared = [];
        if (($xml = $this->zipEntry($zip, 'xl/sharedStrings.xml')) !== false) {
            // عدّ <si في XML الخام قبل التحليل الكامل: عشرات آلاف
            // النصوص المشتركة كانت تُحلَّل كلها قبل فحص العدد.
            if (preg_match_all('/<(?:[A-Za-z_][\w.-]*:)?si(?=[\s>\/])/', $xml) > 50000) {
                $zip->close();
                throw new InvalidArgumentException('ملف Excel يحتوي نصوصًا مشتركة أكثر من المسموح؛ قلّل عدد الصفوف ثم ارفعه.');
            }
            $sharedXml = $this->parseXml($xml);
            if (count($sharedXml->si) > 50000) {
                $zip->close();
                throw new InvalidArgumentException('ملف Excel يحتوي نصوصًا مشتركة أكثر من المسموح؛ قلّل عدد الصفوف ثم ارفعه.');
            }
            foreach ($sharedXml->si as $si) {
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $shared[] = $text;
            }
        }

        $sheetName = $this->firstSheetPath($zip);
        $sheetXml = $sheetName !== null ? $this->zipEntry($zip, $sheetName) : false;
        $zip->close();
        if ($sheetXml === false) {
            throw new InvalidArgumentException('ملف Excel لا يحتوي ورقة بيانات قابلة للقراءة.');
        }
        // عدّ <row في XML الخام قبل xpath: مئات آلاف الصفوف الفارغة
        // كانت تتجاوز حد الصفوف (لا تُضاف للمصفوفة) وتستهلك CPU/ذاكرة.
        if (preg_match_all('/<(?:[A-Za-z_][\w.-]*:)?row(?=[\s>\/])/', $sheetXml) > self::MAX_IMPORT_ROWS + 10000) {
            throw new InvalidArgumentException('عدد صفوف الملف أكبر من الحد المسموح ('.self::MAX_IMPORT_ROWS.' صف)؛ قسّم الملف إلى دفعات أصغر.');
        }
        // عدّ <c نصيًا قبل تحليل الورقة: صفوف ضمن الحد تحمل كلٌّ
        // منها آلاف الخلايا كانت تُحلَّل كلها (SimpleXML/xpath لكل
        // صف) قبل أن يرفضها فحص خلايا الصف. السقف هو أقصى خلايا
        // مشروعة: (الصفوف+5) × أعمدة الصف الواحد.
        if (preg_match_all('/<(?:[A-Za-z_][\w.-]*:)?c(?=[\s>\/])/', $sheetXml)
            > (self::MAX_IMPORT_ROWS + 5) * self::MAX_IMPORT_COLUMNS + 50000) {
            throw new InvalidArgumentException('ملف Excel يحتوي خلايا أكثر من المسموح؛ العناوين المطلوبة فقط: name, email, password.');
        }
        $sheet = $this->parseXml($sheetXml);

        $rows = [];
        $seenRows = 0;
        foreach ($sheet->xpath('//*[local-name()="row"]') ?: [] as $r) {
            // عدّاد تكرارات مستقل عن الصفوف غير الفارغة (حماية ثانية).
            if (++$seenRows > self::MAX_IMPORT_ROWS + 10000) {
                throw new InvalidArgumentException('عدد صفوف الملف أكبر من الحد المسموح ('.self::MAX_IMPORT_ROWS.' صف)؛ قسّم الملف إلى دفعات أصغر.');
            }
            $cells = [];
            $cellElements = $r->xpath('./*[local-name()="c"]') ?: [];
            if (count($cellElements) > self::MAX_IMPORT_COLUMNS) {
                throw new InvalidArgumentException('ملف Excel يحتوي خلايا في الصف أكثر من المسموح ('.self::MAX_IMPORT_COLUMNS.')؛ العناوين المطلوبة فقط: name, email, password.');
            }
            foreach ($cellElements as $c) {
                if (! preg_match('/^([A-Z]+)/', (string) $c['r'], $m)) {
                    continue;
                }
                $col = 0;
                foreach (str_split($m[1]) as $ch) {
                    $col = $col * 26 + ord($ch) - 64;
                }
                if ($col > self::MAX_IMPORT_COLUMNS) {
                    throw new InvalidArgumentException('ملف Excel يحتوي أعمدة أكثر من المسموح؛ العناوين المطلوبة فقط: name, email, password.');
                }
                $type = (string) $c['t'];
                if ($type === 'inlineStr') {
                    // نص مضمّن داخل الخلية (بعض مولّدات Excel/المكتبات).
                    $text = '';
                    foreach ($c->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                        $text .= (string) $t;
                    }
                    $cells[$col - 1] = $text;

                    continue;
                }
                $v = $c->xpath('./*[local-name()="v"]')[0] ?? null;
                $cells[$col - 1] = ($type === 's' && $v !== null)
                    ? ($shared[(int) $v] ?? '') : (string) ($v ?? '');
            }
            if ($cells) {
                ksort($cells);
                // رقم الصف الأصلي في الورقة (Excel يحذف الصفوف
                // الفارغة من XML) حتى تصح أرقام أسطر السجلات.
                $sheetRow = (int) $r['r'];
                $lineIndex = $sheetRow > 0 ? $sheetRow - 1 : $seenRows - 1;
                while (isset($rows[$lineIndex])) {
                    $lineIndex++;
                }
                $rows[$lineIndex] = array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
            }
        }

        return $rows;
    }

    /** مسار أول ورقة من workbook.xml وعلاقاته، مع رجوع لـ sheet1.xml. */
    private function firstSheetPath(\ZipArchive $zip): ?string
    {
        $workbook = $this->zipEntry($zip, 'xl/workbook.xml');
        $rels = $this->zipEntry($zip, 'xl/_rels/workbook.xml.rels');
        // عدّ عناصر workbook/rels نصيًا قبل أي تحليل: عشرات آلاف
        // <sheet>/<Relationship> كانت تُحلَّل وتُمسح كلها بحثًا عن
        // أول ورقة. الرفض صريح لا رجوع صامت لـ sheet1 حتى لا
        // يمر ملف مشوَّه بمسار آخر.
        if ($workbook !== false
            && preg_match_all('/<(?:[A-Za-z_][\w.-]*:)?sheet(?=[\s>\/])/', $workbook) > self::MAX_WORKBOOK_ELEMENTS) {
            throw new InvalidArgumentException('ملف Excel يحتوي أوراقًا أكثر من المسموح؛ أعد حفظه من Excel ثم ارفعه.');
        }
        if ($rels !== false
            && preg_match_all('/<(?:[A-Za-z_][\w.-]*:)?Relationship(?=[\s>\/])/', $rels) > self::MAX_WORKBOOK_ELEMENTS) {
            throw new InvalidArgumentException('ملف Excel يحتوي علاقات أكثر من المسموح؛ أعد حفظه من Excel ثم ارفعه.');
        }
        if ($workbook !== false && $rels !== false) {
            try {
                $wb = $this->parseXml($workbook);
                $sheet = $wb->xpath('//*[local-name()="sheet"]')[0] ?? null;
                $relId = $sheet !== null
                    ? (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id']
                    : '';
                if ($relId !== '') {
                    $relsXml = $this->parseXml($rels);
                    foreach ($relsXml->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
                        if ((string) $rel['Id'] === $relId) {
                            $target = ltrim((string) $rel['Target'], '/');
                            $candidate = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                            if ($zip->locateName($candidate) !== false) {
                                return $candidate;
                            }
                        }
                    }
                }
            } catch (InvalidArgumentException) {
                // نرجع للمسار الافتراضي أدناه.
            }
        }

        return $zip->locateName('xl/worksheets/sheet1.xml') !== false
            ? 'xl/worksheets/sheet1.xml' : null;
    }

    /**
     * قراءة عنصر XLSX بسقف فعلي 5MB مهما كذب الحجم المعلن في
     * ترويسة zip: getFromName بطول محدود لا يفك أكثر من السقف+1.
     */
    private function zipEntry(\ZipArchive $zip, string $name): string|false
    {
        $content = $zip->getFromName($name, 5 * 1024 * 1024 + 1);
        if ($content !== false && strlen($content) > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('حجم محتوى ملف Excel بعد فك الضغط أكبر من المسموح؛ قلّل عدد الصفوف ثم ارفعه.');
        }

        return $content;
    }

    private function parseXml(string $xml): \SimpleXMLElement
    {
        // رفض DOCTYPE (كيانات خارجية/توسيع كيانات) وتحليل بلا شبكة.
        // بايتات صفرية/BOM تعني UTF-16: DOCTYPE المشفَّر UTF-16 كان
        // يتجاوز فحص النص الخام ثم يفكّه محلل XML. XML ملفات xlsx
        // الشرعية UTF-8 بلا بايتات صفرية أبدًا.
        if (str_contains($xml, "\0")
            || str_starts_with($xml, "\xFF\xFE")
            || str_starts_with($xml, "\xFE\xFF")
            || stripos($xml, '<!DOCTYPE') !== false) {
            throw new InvalidArgumentException('ملف Excel يحتوي بنية XML غير مسموحة؛ أعد حفظه من Excel ثم ارفعه.');
        }
        $previous = libxml_use_internal_errors(true);
        $parsed = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        libxml_use_internal_errors($previous);
        if ($parsed === false) {
            throw new InvalidArgumentException('تعذر قراءة بنية ملف Excel؛ تأكد أنه ملف xlsx سليم.');
        }

        return $parsed;
    }
}
