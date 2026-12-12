<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Checks\PathPattern;
use App\Http\Controllers\Controller;
use App\Models\BackupCheck;
use App\Services\JohnnyCliService;
use App\Support\RuleSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Settings → Backup checks: what should be in the buckets, and when to look.
 */
class BackupCheckController extends Controller
{
    public function __construct(private JohnnyCliService $johnny) {}

    public function index(): View
    {
        return view('admin.backup-checks.index', [
            'checks' => BackupCheck::query()->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new BackupCheck([
            'every' => 'daily', 'at' => '08:00', 'day' => 1, 'enabled' => true, 'day_offset' => 0,
            'path' => 'backups/{yyyy}-{mm}-{dd}/',
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $check = BackupCheck::query()->create($this->validated($request));

        return redirect()->route('backup-checks.index')->with('status', "Check \"{$check->name}\" saved: next run {$check->nextRunAt()?->format('Y-m-d H:i')}.");
    }

    public function edit(BackupCheck $check): View
    {
        return $this->form($check);
    }

    public function update(Request $request, BackupCheck $check): RedirectResponse
    {
        $check->update($this->validated($request));

        return redirect()->route('backup-checks.index')->with('status', "Check \"{$check->name}\" saved.");
    }

    public function destroy(BackupCheck $check): RedirectResponse
    {
        $check->delete();

        return redirect()->route('backup-checks.index')->with('status', "Check \"{$check->name}\" deleted.");
    }

    /**
     * Run it now, in the background: testing an archive takes as long as downloading it.
     */
    public function run(BackupCheck $check): RedirectResponse
    {
        $check->forceFill(['status' => BackupCheck::RUNNING])->save();
        Audit::action('backup-checks.run', $check);
        $php = (string) (config('services.johnny.transfers.php') ?: (new PhpExecutableFinder)->find(false) ?: 'php');

        Process::path(base_path())->run(['sh', '-c', sprintf(
            'nohup %s %s johnny:backup-checks --check=%d >/dev/null 2>&1 </dev/null &',
            escapeshellarg($php),
            escapeshellarg(base_path('artisan')),
            $check->id,
        )]);

        return redirect()->route('backup-checks.index')->with('status', "Check \"{$check->name}\" is running: reload the page in a moment.");
    }

    private function form(BackupCheck $check): View
    {
        return view('admin.backup-checks.form', [
            'check' => $check,
            'buckets' => $this->johnny->listAllBucketNamesFromGarage(),
            'every' => RuleSchedule::EVERY,
            'days' => RuleSchedule::DAYS,
            'variables' => PathPattern::VARIABLES,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'bucket' => ['required', 'string', Rule::in($this->johnny->listAllBucketNamesFromGarage())],
            'path' => ['required', 'string', 'max:1024', 'not_regex:/^\s*$/', function (string $attribute, mixed $value, \Closure $fail) {
                if ($unknown = PathPattern::unknown((string) $value)) {
                    $fail('Unknown variable: '.implode(', ', $unknown).'. Use {yyyy}, {yy}, {mm}, {dd}, {hh} or {date}.');
                }
            }],
            'day_offset' => ['required', 'integer', 'between:0,31'],
            'min_size' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'min_size_unit' => ['nullable', 'in:KB,MB,GB'],
            'min_files' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'max_age_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            ...RuleSchedule::validation(''),
        ], [
            'bucket.in' => 'This bucket does not exist on Johnny.',
        ]);

        $unit = ['KB' => 1024, 'MB' => 1024 ** 2, 'GB' => 1024 ** 3][$validated['min_size_unit'] ?? 'MB'];

        return [
            'name' => $validated['name'],
            'bucket' => $validated['bucket'],
            'path' => ltrim(trim($validated['path']), '/'),
            'day_offset' => (int) $validated['day_offset'],
            'min_bytes' => $validated['min_size'] !== null ? (int) round((float) $validated['min_size'] * $unit) : null,
            'min_files' => $validated['min_files'] ?? null,
            'max_age_hours' => $validated['max_age_hours'] ?? null,
            'test_archive' => $request->boolean('test_archive'),
            'every' => $validated['every'],
            'at' => $validated['at'],
            'day' => (int) ($validated['day'] ?? 1),
            'enabled' => $request->boolean('enabled'),
        ];
    }
}
