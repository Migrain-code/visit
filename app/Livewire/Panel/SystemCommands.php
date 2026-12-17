<?php

namespace App\Livewire\Panel;

use App\Models\CommandRun;
use App\Services\Admin\CommandRunner;
use App\Support\Console\CommandCatalog;
use App\Support\Console\DatabaseState;
use App\Support\Console\SystemStatus;
use Illuminate\Support\Str;
use Throwable;

/**
 * Terminal erişimi olmayan sunucu için komut ekranı.
 *
 * Yalnız site ayarlarını yöneten görür. Yalnız CommandCatalog'daki komutlar, oradaki sabit
 * parametrelerle çalışır; serbest komut yazılacak bir alan yoktur. Her çalıştırma onay ister.
 */
class SystemCommands extends PanelPage
{
    /** Onay penceresindeki komut. */
    public ?string $confirmKey = null;

    /** Açık çıktı (geçmişte). */
    public ?int $openRun = null;

    public function mount(): void
    {
        abort_unless($this->user()->managesSettings(), 403);
    }

    public function ask(string $key): void
    {
        abort_unless($this->user()->managesSettings(), 403);
        $this->confirmKey = CommandCatalog::find($key) ? $key : null;
    }

    public function cancel(): void
    {
        $this->confirmKey = null;
    }

    public function run(): void
    {
        abort_unless($this->user()->managesSettings(), 403);

        $key = (string) $this->confirmKey;
        $this->confirmKey = null;
        $definition = CommandCatalog::find($key);
        $runner = app(CommandRunner::class);

        if (! $definition) {
            $this->toast('Bu komut panelden çalıştırılamaz.', 'error');

            return;
        }

        if ($runner->tableReady() && CommandRun::query()->where('command_key', $key)->active()->exists()) {
            $this->toast($definition['label'].' zaten çalışıyor.', 'warn');

            return;
        }

        try {
            $run = $runner->start($key, $this->user());
        } catch (Throwable $e) {
            $this->toast('Çalıştırılamadı: '.$e->getMessage(), 'error');

            return;
        }

        $this->openRun = $run->exists ? (int) $run->getKey() : null;
        DatabaseState::forget();

        match ($run->status) {
            CommandRun::QUEUED => $this->toast($definition['label'].' sıraya alındı. '
                .(SystemStatus::queueHealthy() ? 'Bir dakika içinde çalışır.' : 'Kuyruk işçisi çalışmıyor; cron kurulana kadar bekler.'), 'ok'),
            CommandRun::SUCCEEDED => $this->toast($definition['label'].' tamamlandı.', 'ok'),
            default => $this->toast($definition['label'].' başarısız oldu. Çıktı aşağıda.', 'error'),
        };
    }

    public function toggleRun(int $id): void
    {
        $this->openRun = $this->openRun === $id ? null : $id;
    }

    public function render()
    {
        $runner = app(CommandRunner::class);
        $tableReady = $runner->tableReady();

        if ($tableReady) {
            $runner->expireStaleRuns();
        }

        $runs = $tableReady ? CommandRun::query()->with('user:id,name')->latest('id')->limit(25)->get() : collect();
        $activeKeys = $tableReady ? CommandRun::query()->active()->pluck('command_key')->all() : [];

        return $this->page('livewire.panel.system-commands', [
            'tableReady' => $tableReady,
            'pendingMigrations' => DatabaseState::pendingCount(),
            'groups' => CommandCatalog::grouped(),
            'groupLabels' => CommandCatalog::GROUPS,
            'runs' => $runs,
            'activeKeys' => $activeKeys,
            'hasActive' => $activeKeys !== [],
            'health' => SystemStatus::health(),
            'cron' => SystemStatus::cronLines(),
            'storageLink' => SystemStatus::storageLink(),
            'deployment' => SystemStatus::deployment(),
            'confirm' => $this->confirmKey ? CommandCatalog::find($this->confirmKey) : null,
            'commandLine' => fn (array $definition) => CommandCatalog::commandLine($definition),
            'limit' => fn (?string $text, int $length) => Str::limit((string) $text, $length),
        ], 'Sistem komutları');
    }
}
