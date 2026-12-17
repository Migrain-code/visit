<div @if ($hasActive) wire:poll.5s @endif>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.settings') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Sistem komutları</h1><span class="p-head__sub">Bakım, önbellek, otomatik görevler</span></div>
    </header>

    <section class="p-section" style="padding-top:4px;max-width:900px">
        @if ($pendingMigrations > 0)
            <div class="p-note p-note--warn"><x-panel.icon name="alert" :size="18" /><span><b>Veritabanı güncel değil ({{ $pendingMigrations }} değişiklik bekliyor).</b> Aşağıdan "Veritabanını güncelle"yi çalıştır; bitince panelin geri kalanı açılır.</span></div>
        @endif

        @unless ($tableReady)
            <div class="p-note p-note--warn"><x-panel.icon name="alert" :size="18" /><span><b>Önce "Veritabanını güncelle"yi çalıştır.</b> Yeni kodun tabloları henüz yok; komut geçmişi ve arka plan komutları bundan sonra çalışır.</span></div>
        @endunless

        {{-- Otomatik görevler: cron ve kuyruk nabzı --}}
        <div class="p-sysgrid">
            @foreach ([
                ['Zamanlayıcı', $health['scheduler_ok'], $health['scheduler_last'], 'Hatırlatmalar, otomatik yerleştirme, günlük özet'],
                ['Kuyruk işçisi', $health['queue_ok'], $health['queue_last'], 'Bildirimler ve arka plan komutları'],
            ] as [$name, $ok, $last, $what])
                <div @class(['p-card p-syscard', 'is-ok' => $ok, 'is-bad' => ! $ok])>
                    <div class="p-row-between"><strong>{{ $name }}</strong><span @class(['p-tag', 'p-tag--ok' => $ok, 'p-tag--danger' => ! $ok])><x-panel.icon :name="$ok ? 'check' : 'x'" :size="13" />{{ $ok ? 'Çalışıyor' : 'Çalışmıyor' }}</span></div>
                    <span class="p-small p-muted">{{ $what }}</span>
                    <span class="p-small">
                        @if ($last)
                            Son sinyal {{ $last->diffForHumans() }} · {{ $last->timezone('Europe/Istanbul')->format('d.m H:i') }}
                        @elseif ($name === 'Kuyruk işçisi' && $health['queue_connection'] === 'sync')
                            Kuyruk "sync": işler hemen çalışır, işçi gerekmez.
                        @else
                            Hiç sinyal yok. Cron kurulmamış ya da çalışmıyor.
                        @endif
                    </span>
                </div>
            @endforeach
        </div>
        <p class="p-small p-muted" style="margin:0 4px">
            Kuyruk: <b>{{ $health['queue_connection'] }}</b>
            @if ($health['pending_jobs'] !== null) · bekleyen iş <b>{{ $health['pending_jobs'] }}</b>@endif
            @if ($health['failed_jobs'] !== null) · başarısız iş <b @class(['p-danger' => $health['failed_jobs'] > 0])>{{ $health['failed_jobs'] }}</b>@endif
            · PHP <b>{{ $health['php_version'] }}</b>
        </p>

        @unless ($health['scheduler_ok'] && $health['queue_ok'])
            <div class="p-card">
                <div><strong>Cron kurulumu</strong><p class="p-small p-muted" style="margin-top:4px">Hosting panelinde (cPanel → Cron Jobs) bu iki görevi <b>her dakika</b> (<code>* * * * *</code>) çalışacak şekilde ekle.</p></div>
                @foreach ([['1. Zamanlayıcı', $cron['schedule']], ['2. Kuyruk işçisi', $cron['queue']]] as [$title, $line])
                    <div class="p-codeblock" x-data="{ copied: false }">
                        <div class="p-row-between"><span class="p-small" style="font-weight:700">{{ $title }}</span>
                            <button type="button" class="p-link" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($line) }}); copied = true; setTimeout(() => copied = false, 1500)"><span x-show="!copied">Kopyala</span><span x-show="copied" x-cloak>Kopyalandı</span></button>
                        </div>
                        <pre>{{ $line }}</pre>
                    </div>
                @endforeach
                <p class="p-help">PHP yolu bu sitenin sürümüne ({{ $health['php_version'] }}) göre yazıldı: <code>{{ $cron['php'] }}</code>. Kaydettikten bir-iki dakika sonra göstergeler yeşile döner.</p>
            </div>
        @endunless

        {{-- Sürüm --}}
        <div class="p-card">
            <div class="p-row-between" style="flex-wrap:wrap;gap:6px 12px">
                <span class="p-small">Sunucudaki kod <code class="p-codechip">{{ $deployment['commit'] ?? 'bilinmiyor' }}</code>@if ($deployment['code_at']) · {{ $deployment['code_at']->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}@endif</span>
                @if ($deployment['build_at'])<span class="p-small p-muted">Derlenmiş dosyalar {{ $deployment['build_at']->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>@endif
            </div>
            @if ($deployment['mismatch'])
                <div class="p-note p-note--danger"><x-panel.icon name="alert" :size="18" /><span><b>Derlenmiş dosyalar koddan yeni.</b> public/build yüklenmiş ama kod güncellenmemiş görünüyor. cPanel → Git Version Control → "Update from Remote" ile kodu güncelle.</span></div>
            @endif
        </div>
    </section>

    {{-- Komutlar --}}
    @foreach ($groups as $groupKey => $commands)
        @continue($commands === [])
        <section class="p-section" style="max-width:900px">
            <h2 class="p-eyebrow">{{ $groupLabels[$groupKey] ?? $groupKey }}</h2>
            <div class="p-card p-card--flat">
                @foreach ($commands as $key => $command)
                    @php $active = in_array($key, $activeKeys, true); @endphp
                    <div class="p-cmd" wire:key="cmd-{{ $key }}">
                        <div class="p-cmd__main">
                            <div class="p-cmd__title">
                                <strong>{{ $command['label'] }}</strong>
                                @if ($command['mode'] === 'background')<span class="p-tag p-tag--soft">Arka planda</span>@endif
                                @if ($command['danger'])<span class="p-tag p-tag--warn">Dikkat</span>@endif
                                @if ($active)<span class="p-tag p-tag--info">Çalışıyor</span>@endif
                            </div>
                            <p class="p-cmd__text">{{ $command['description'] }}</p>
                            <code class="p-cmd__code">php artisan {{ $commandLine($command) }}</code>
                            @if ($key === 'storage-link')
                                @if ($storageLink['exists'])
                                    <span class="p-tag p-tag--ok" style="align-self:flex-start"><x-panel.icon name="check" :size="13" />Kurulu</span>
                                @else
                                    <span class="p-tag p-tag--danger" style="align-self:flex-start;white-space:normal">Kurulu değil: yüklenen görseller sitede görünmüyor</span>
                                    @unless ($storageLink['php'])
                                        <div class="p-codeblock" x-data="{ copied: false }">
                                            <div class="p-row-between"><span class="p-small">Hosting PHP'den kurmaya izin vermiyor: bu satırı her dakika çalışan bir cron olarak ekle, "Kurulu" görününce sil.</span>
                                                <button type="button" class="p-link" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($storageLink['cron']) }}); copied = true; setTimeout(() => copied = false, 1500)"><span x-show="!copied">Kopyala</span><span x-show="copied" x-cloak>Kopyalandı</span></button>
                                            </div>
                                            <pre>{{ $storageLink['cron'] }}</pre>
                                        </div>
                                    @endunless
                                @endif
                            @endif
                        </div>
                        <button type="button" @class(['p-btn p-btn--sm p-cmd__run', 'p-btn--danger' => $command['danger'], 'p-btn--white' => ! $command['danger']]) wire:click="ask('{{ $key }}')" @disabled($active)>
                            <x-panel.icon :name="$command['mode'] === 'background' ? 'list' : 'arrow-r'" :size="15" />{{ $command['mode'] === 'background' ? 'Sıraya al' : 'Çalıştır' }}
                        </button>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    {{-- Geçmiş --}}
    <section class="p-section" style="max-width:900px">
        <div class="p-sechead"><h2 class="p-eyebrow">Son çalıştırmalar</h2><span class="p-muted">son 25 · 30 gün saklanır</span></div>
        @if ($runs->isEmpty())
            <div class="p-empty"><x-panel.icon name="list" :size="26" /><strong>Henüz komut çalıştırılmadı</strong></div>
        @else
            <div class="p-card p-card--flat">
                @foreach ($runs as $run)
                    @php
                        $label = \App\Support\Console\CommandCatalog::find($run->command_key)['label'] ?? $run->command_key;
                        $tone = ['succeeded' => 'ok', 'failed' => 'danger', 'running' => 'info', 'queued' => 'soft'][$run->status] ?? 'soft';
                        $isOpen = $openRun === $run->id || ($loop->first && $openRun === null && $run->status === \App\Models\CommandRun::FAILED);
                    @endphp
                    <div class="p-runrow" wire:key="run-{{ $run->id }}">
                        <button type="button" class="p-runrow__head" wire:click="toggleRun({{ $run->id }})" aria-expanded="{{ $isOpen ? 'true' : 'false' }}">
                            <span class="p-tag p-tag--{{ $tone }}">{{ \App\Models\CommandRun::STATUS_LABELS[$run->status] ?? $run->status }}</span>
                            <span class="p-runrow__main"><strong>{{ $label }}</strong><small>{{ $run->user?->name ?? 'Sistem' }} · {{ $run->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}@if ($run->durationLabel()) · {{ $run->durationLabel() }}@endif</small></span>
                            <x-panel.icon :name="$isOpen ? 'chev-up' : 'chev-down'" :size="16" />
                        </button>
                        @if ($isOpen)
                            <div class="p-runrow__body">
                                <code class="p-cmd__code">php artisan {{ $run->command_line }}</code>
                                @if ($run->output)
                                    <pre class="p-output">{{ $run->output }}</pre>
                                @elseif ($run->isActive())
                                    <p class="p-small p-muted">{{ $run->status === \App\Models\CommandRun::QUEUED ? 'Kuyruk işçisinin almasını bekliyor…' : 'Çalışıyor…' }}</p>
                                @else
                                    <p class="p-small p-muted">Komut çıktı üretmedi.</p>
                                @endif
                                @if ($run->exit_code !== null)<span class="p-small p-muted">Çıkış kodu: {{ $run->exit_code }}</span>@endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Onay --}}
    @if ($confirm)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="cmd-title" x-data x-on:keydown.escape.window="$wire.cancel()">
            <div class="p-sheet__backdrop" wire:click="cancel"></div>
            <div class="p-sheet__panel">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="cmd-title">{{ $confirm['label'] }}</h2><p class="p-sheet__sub">{{ $confirm['mode'] === 'background' ? 'Arka planda çalışır; sonucu geçmişte görürsün.' : 'Hemen çalışır, birkaç saniye sürebilir.' }}</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="cancel" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <p class="p-small" style="line-height:1.5">{{ $confirm['description'] }}</p>
                <code class="p-cmd__code">php artisan {{ $commandLine($confirm) }}</code>
                @if ($confirm['danger'])
                    <div class="p-note p-note--warn"><x-panel.icon name="alert" :size="18" /><span>Bu komut dikkat ister. Emin değilsen vazgeç.</span></div>
                @endif
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="cancel">Vazgeç</button>
                    <button type="button" @class(['p-btn', 'p-btn--danger' => $confirm['danger']]) wire:click="run" wire:loading.attr="disabled" wire:target="run">
                        <span wire:loading.remove wire:target="run">Evet, çalıştır</span><span wire:loading wire:target="run">Çalışıyor…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
