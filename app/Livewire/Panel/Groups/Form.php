<?php

namespace App\Livewire\Panel\Groups;

use App\Enums\DepartureStatus;
use App\Enums\GroupStatus;
use App\Livewire\Panel\PanelPage;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Services\Groups\GroupSaver;
use App\Support\BirthDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Yolcu ekle (/panel/yolcu-ekle) ve grup düzenle (/panel/gruplar/{id}/duzenle).
 *
 * Bir talepten açılırsa ("Gruba dönüştür": ?talep=ID) başvuran ve arkadaşları yolcu
 * satırı olarak gelir; kaydedince talep "Kayıt oldu" olur.
 */
class Form extends PanelPage
{
    #[Locked]
    public ?int $groupId = null;

    #[Locked]
    public ?int $requestId = null;

    #[Url(as: 'tur', history: false)]
    public ?int $tourId = null;

    public string $status = 'confirmed';

    public string $name = '';

    public ?string $totalPrice = null;

    public bool $customTotal = false;

    public ?string $paidAmount = null;

    public string $notes = '';

    /** @var array<int, array<string, mixed>> */
    public array $passengers = [];

    public function mount(?TourGroup $group = null): void
    {
        if ($group?->exists) {
            $this->authorize('update', $group);
            $this->fillFromGroup($group);

            return;
        }

        $this->authorize('create', TourGroup::class);

        if ($this->tourId && ! $this->tourOptions()->contains('id', $this->tourId)) {
            $this->tourId = null;
        }

        $this->tourId ??= $this->tourOptions()->first(fn ($t) => ! $t->is_full)?->id;
        $this->passengers = [$this->blankPassenger()];

        if ($request = ReservationRequest::find(request()->query('talep'))) {
            $this->fillFromRequest($request);
        }
    }

    private function fillFromGroup(TourGroup $group): void
    {
        $this->groupId = $group->getKey();
        $this->tourId = $group->tour_departure_id;
        $this->status = $group->status->value;
        $this->name = (string) $group->name;
        $this->paidAmount = $group->paid_amount !== null && (float) $group->paid_amount > 0 ? $this->number($group->paid_amount) : null;
        $this->notes = (string) $group->notes;

        $this->passengers = $group->passengers->map(fn ($p) => [
            'id' => $p->id,
            'first_name' => $p->first_name,
            'last_name' => $p->last_name,
            'phone' => (string) $p->phone,
            'tc_no' => (string) $p->tc_no,
            'passport_no' => (string) $p->passport_no,
            'is_foreign' => (bool) $p->is_foreign,
            'pickup_point' => (string) $p->pickup_point,
            'gender' => $p->gender?->value,
            'age' => $p->age !== null ? (string) $p->age : '',
            'birth_date' => BirthDate::format($p->birth_date),
            'notes' => (string) $p->notes,
        ])->all() ?: [$this->blankPassenger()];

        $expected = $this->expectedTotal();

        if ($group->total_price !== null && ($expected === null || abs((float) $group->total_price - $expected) > 0.009)) {
            $this->customTotal = true;
            $this->totalPrice = $this->number($group->total_price);
        }
    }

    private function fillFromRequest(ReservationRequest $request): void
    {
        if (! auth()->user()->can('convert', $request)) {
            return;
        }

        $this->requestId = $request->getKey();

        if ($request->tour_departure_id && $this->tourOptions()->contains('id', $request->tour_departure_id)) {
            $this->tourId = $request->tour_departure_id;
        }

        $this->notes = (string) $request->message;

        $people = $request->people;
        $missing = max(0, min(GroupSaver::MAX_PASSENGERS, (int) $request->people_count) - count($people));

        $this->passengers = collect($people)
            ->map(fn (array $person) => [
                'first_name' => Str::contains($person['name'], ' ') ? Str::beforeLast($person['name'], ' ') : $person['name'],
                'last_name' => Str::contains($person['name'], ' ') ? Str::afterLast($person['name'], ' ') : '',
                'phone' => (string) ($person['phone'] ?? ''),
                'pickup_point' => (string) $request->pickup_point,
                // Katılım formunda istenen ek bilgiler (ayarlara göre; eski taleplerde yoktur).
                'is_foreign' => (bool) ($person['is_foreign'] ?? false),
                'tc_no' => (string) ($person['tc_no'] ?? ''),
                'passport_no' => (string) ($person['passport_no'] ?? ''),
                'birth_date' => BirthDate::format($person['birth_date'] ?? null),
                'gender' => $person['gender'] ?? null,
            ] + $this->blankPassenger())
            ->concat(array_fill(0, $missing, ['pickup_point' => (string) $request->pickup_point] + $this->blankPassenger()))
            ->take(GroupSaver::MAX_PASSENGERS)
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function blankPassenger(): array
    {
        return [
            'id' => null, 'first_name' => '', 'last_name' => '', 'phone' => '', 'tc_no' => '', 'passport_no' => '',
            'is_foreign' => false, 'pickup_point' => '', 'gender' => null, 'age' => '', 'birth_date' => '', 'notes' => '',
        ];
    }

    public function addPassenger(): void
    {
        if (count($this->passengers) >= GroupSaver::MAX_PASSENGERS) {
            $this->toast('Bir grupta en çok '.GroupSaver::MAX_PASSENGERS.' yolcu olabilir.', 'error');

            return;
        }

        // Yeni yolcu, bir önceki yolcunun biniş noktasıyla başlar (çoğu grup aynı yerden biner).
        $last = end($this->passengers) ?: [];
        $this->passengers[] = ['pickup_point' => (string) ($last['pickup_point'] ?? '')] + $this->blankPassenger();
    }

    public function removePassenger(int $index): void
    {
        if (count($this->passengers) <= 1) {
            return;
        }

        unset($this->passengers[$index]);
        $this->passengers = array_values($this->passengers);
        $this->resetValidation();
    }

    public function pickTour(int $id): void
    {
        if ($this->tourOptions()->contains('id', $id)) {
            $this->tourId = $id;
            $this->resetValidation('passengers.*.tc_no');
        }
    }

    public function setGender(int $index, string $gender): void
    {
        if (isset($this->passengers[$index]) && in_array($gender, ['female', 'male'], true)) {
            $this->passengers[$index]['gender'] = $gender;
        }
    }

    public function save()
    {
        $group = $this->groupId ? TourGroup::query()->findOrFail($this->groupId) : null;
        $group ? $this->authorize('update', $group) : $this->authorize('create', TourGroup::class);

        if (! $this->tourOptions()->contains('id', $this->tourId)) {
            $this->addError('tour_departure_id', 'Kayda açık bir tur seç.');
            $this->toast('Kayda açık bir tur seç.', 'error');

            return null;
        }

        $data = $this->payload();
        $validator = validator($data, GroupSaver::rules($data, $group), [], GroupSaver::attributes());

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->toast('Eksik ya da hatalı alanlar var. Kırmızı alanlara bak.', 'error');

            return null;
        }

        $request = $this->requestId ? ReservationRequest::find($this->requestId) : null;
        $result = app(GroupSaver::class)->save($validator->validated() + ['passengers' => $data['passengers']], $this->user(), $group, $request);
        $saved = $result['group'];

        $vehicleText = $saved->vehicle
            ? 'Araç: '.$saved->vehicle->shortLabel()
            : ($result['released'] ? 'Araca sığmadı, araçtan çıkarıldı' : 'Araç ataması bekliyor');

        $this->flash($saved->name.' kaydedildi · '.$saved->passenger_count.' yolcu. '.$vehicleText.'.');

        if ($group) {
            return redirect()->route('panel.groups', ['acik' => $saved->getKey()]);
        }

        return $request
            ? redirect()->route('panel.requests')
            : redirect()->route('panel.groups.create', ['tur' => $saved->tour_departure_id]);
    }

    public function delete()
    {
        $group = TourGroup::query()->findOrFail($this->groupId);
        $this->authorize('delete', $group);

        $name = $group->name;
        $group->passengers()->get()->each->delete();
        $group->delete();

        $this->flash($name.' silindi.');

        return redirect()->route('panel.groups');
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'tour_departure_id' => $this->tourId,
            'status' => $this->status,
            'name' => $this->name,
            'total_price' => $this->customTotal ? $this->decimal($this->totalPrice) : null,
            'paid_amount' => $this->decimal($this->paidAmount),
            'notes' => $this->notes,
            'passengers' => collect($this->passengers)->map(fn (array $p) => [
                'id' => $p['id'] ?? null,
                'first_name' => trim((string) ($p['first_name'] ?? '')),
                'last_name' => trim((string) ($p['last_name'] ?? '')),
                'phone' => trim((string) ($p['phone'] ?? '')),
                'tc_no' => preg_replace('/\D/', '', (string) ($p['tc_no'] ?? '')) ?: null,
                'passport_no' => trim((string) ($p['passport_no'] ?? '')) ?: null,
                'is_foreign' => (bool) ($p['is_foreign'] ?? false),
                'pickup_point' => trim((string) ($p['pickup_point'] ?? '')),
                'gender' => $p['gender'] ?? null,
                'age' => ($p['age'] ?? '') === '' ? null : $p['age'],
                'birth_date' => trim((string) ($p['birth_date'] ?? '')) ?: null,
                'notes' => trim((string) ($p['notes'] ?? '')),
            ])->values()->all(),
        ];
    }

    private function decimal(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        // "1.250,50" ve "1250.5" ikisi de kabul edilir.
        $clean = str_replace([' ', '₺'], '', $value);
        $clean = str_contains($clean, ',') ? str_replace(['.', ','], ['', '.'], $clean) : $clean;

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function number(mixed $value): string
    {
        $value = (float) $value;

        return abs($value - round($value)) < 0.005 ? (string) (int) round($value) : number_format($value, 2, ',', '');
    }

    /** İstek boyunca tur listesi (Livewire bunu tarayıcıya göndermez). */
    protected ?Collection $tourCache = null;

    /** Seçilebilen turlar: kayda açık ve tarihi geçmemiş (düzenlemede grubun turu da). */
    private function tourOptions(): Collection
    {
        return $this->tourCache ??= TourDeparture::query()
            ->withSeatStats()
            ->where(function (Builder $q) {
                $q->where(fn (Builder $open) => $open->where('status', DepartureStatus::Open->value)->where('starts_at', '>=', now()->startOfDay()));

                if ($this->groupId) {
                    $q->orWhereHas('groups', fn (Builder $g) => $g->whereKey($this->groupId));
                }
            })
            ->orderBy('starts_at')
            ->get();
    }

    private function expectedTotal(): ?float
    {
        $tour = $this->tourOptions()->firstWhere('id', $this->tourId);

        return $tour?->effective_price !== null ? $tour->effective_price * count($this->passengers) : null;
    }

    public function render()
    {
        $tours = $this->tourOptions();
        $tour = $tours->firstWhere('id', $this->tourId);
        $total = $this->customTotal ? $this->decimal($this->totalPrice) : $this->expectedTotal();
        $paid = (float) $this->decimal($this->paidAmount);

        return $this->page('livewire.panel.groups.form', [
            'tours' => $tours,
            'tour' => $tour,
            'total' => $total,
            'remaining' => $total !== null ? max(0, $total - $paid) : null,
            // Turun buluşma noktaları; tanımlı değilse ayarlardaki biniş noktaları.
            'pickupPoints' => $tour?->pickup_options ?? pickup_points(),
            'editing' => (bool) $this->groupId,
            'canDelete' => $this->groupId && auth()->user()->can('delete', TourGroup::find($this->groupId)),
            'fromRequest' => $this->requestId ? ReservationRequest::find($this->requestId) : null,
        ], $this->groupId ? 'Grubu düzenle' : 'Yolcu ekle', ['hideTabs' => true]);
    }
}
