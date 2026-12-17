<?php

namespace App\Livewire\Panel;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Panel sayfalarının ortak tabanı: düzen (layouts.panel), başlık, kısa bildirim (toast).
 */
abstract class PanelPage extends Component
{
    protected function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $layout  hideTabs: alt sekmeleri gizle (formlarda yapışkan kaydet çubuğu var)
     */
    protected function page(string $view, array $data, string $title, array $layout = []): View
    {
        return view($view, $data)
            ->layout('layouts.panel', $layout + ['hideTabs' => false])
            ->title($title.' · '.site_name());
    }

    /** Ekranın altında kısa süre görünen bilgi ("Kaydedildi"). */
    protected function toast(string $message, string $type = 'ok'): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }

    /** Sayfa yenilendiğinde gösterilecek bilgi (yönlendirmeden sonra). */
    protected function flash(string $message, string $type = 'ok'): void
    {
        session()->flash('toast', ['message' => $message, 'type' => $type]);
    }
}
