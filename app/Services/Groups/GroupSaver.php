<?php

namespace App\Services\Groups;

use App\Enums\Gender;
use App\Enums\GroupStatus;
use App\Models\Passenger;
use App\Models\ReservationRequest;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\User;
use App\Rules\TcKimlikNo;
use App\Support\BirthDate;
use App\Support\Notifications\Notify;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "Yolcu ekle" kaydı: grup + yolcu satırları tek işlemde.
 *
 * Kurallar: kesin kayıtta kimlik ve cinsiyet zorunlu,
 * TC 11 hane, aynı kişi aynı tura (başka grupta da olsa) iki kez yazılamaz.
 * Grup bölünmez: büyüyüp aracına sığmayan grup araçtan çıkar (TourGroup::refreshPassengerCount).
 */
class GroupSaver
{
    public const MAX_PASSENGERS = 60;

    /**
     * @param  array<string, mixed>  $data  tour_departure_id, status, name, total_price, paid_amount, notes, passengers[]
     * @return array<string, mixed>
     */
    public static function rules(array $data, ?TourGroup $group = null): array
    {
        $departureId = $data['tour_departure_id'] ?? null;
        $strict = ($data['status'] ?? GroupStatus::Confirmed->value) !== GroupStatus::Pending->value;
        $ownIds = $group ? $group->passengers()->pluck('id')->all() : [];

        $rules = [
            'tour_departure_id' => ['required', 'integer', Rule::exists('tour_departures', 'id')],
            'status' => ['required', Rule::in(array_map(fn (GroupStatus $s) => $s->value, GroupStatus::cases()))],
            'name' => ['nullable', 'string', 'max:100'],
            'total_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'passengers' => ['required', 'array', 'min:1', 'max:'.self::MAX_PASSENGERS],
            'passengers.*.id' => ['nullable', 'integer'],
            'passengers.*.first_name' => ['required', 'string', 'max:60'],
            'passengers.*.last_name' => ['required', 'string', 'max:60'],
            'passengers.*.phone' => ['nullable', 'string', 'max:30'],
            'passengers.*.pickup_point' => ['nullable', 'string', 'max:150'],
            'passengers.*.age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'passengers.*.birth_date' => ['nullable', 'string', 'max:20', BirthDate::rule()],
            'passengers.*.notes' => ['nullable', 'string', 'max:255'],
            'passengers.*.is_foreign' => ['boolean'],
            'passengers.*.gender' => [$strict ? 'required' : 'nullable', Rule::in(array_map(fn (Gender $g) => $g->value, Gender::cases()))],
        ];

        $rows = array_values((array) ($data['passengers'] ?? []));

        // Aynı TC formda iki satıra yazılamaz. ("distinct" kuralı satır satır yazılan
        // anahtarlarda (passengers.0.tc_no) çalışmaz; sayım burada yapılır.)
        $tcCounts = collect($rows)
            ->reject(fn ($row) => ! empty($row['is_foreign']))
            ->map(fn ($row) => preg_replace('/\D/', '', (string) ($row['tc_no'] ?? '')))
            ->filter()
            ->countBy()
            ->all();

        foreach ($rows as $i => $row) {
            if (! empty($row['is_foreign'])) {
                $rules["passengers.$i.passport_no"] = [$strict ? 'required' : 'nullable', 'string', 'max:30'];
            } else {
                $rules["passengers.$i.tc_no"] = [
                    $strict ? 'required' : 'nullable', 'string', new TcKimlikNo,
                    self::notRepeated($tcCounts),
                    self::uniqueInDeparture($departureId, $ownIds),
                ];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'tour_departure_id' => 'tur',
            'passengers.*.first_name' => 'ad',
            'passengers.*.last_name' => 'soyad',
            'passengers.*.tc_no' => 'TC kimlik no',
            'passengers.*.passport_no' => 'pasaport no',
            'passengers.*.gender' => 'cinsiyet',
            'passengers.*.age' => 'yaş',
            'passengers.*.birth_date' => 'doğum tarihi',
            'passengers.*.phone' => 'telefon',
            'paid_amount' => 'alınan ödeme',
            'total_price' => 'toplam tutar',
        ];
    }

    /** @param  array<string, int>  $counts  formdaki TC => kaç satırda yazıldığı */
    private static function notRepeated(array $counts): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($counts): void {
            $value = preg_replace('/\D/', '', (string) $value);

            if ($value !== '' && ($counts[$value] ?? 0) > 1) {
                $fail('Bu TC formda birden çok yolcuya yazılmış.');
            }
        };
    }

    /** Aynı TC aynı turda (iptal olmayan başka bir grupta) kayıtlı mı? */
    private static function uniqueInDeparture(mixed $departureId, array $ownIds): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($departureId, $ownIds): void {
            $value = preg_replace('/\D/', '', (string) $value);

            if ($value === '' || blank($departureId)) {
                return;
            }

            $duplicate = Passenger::query()
                ->where('tc_no', $value)
                ->when($ownIds !== [], fn (Builder $q) => $q->whereNotIn('id', $ownIds))
                ->whereHas('group', fn (Builder $q) => $q
                    ->where('tour_departure_id', $departureId)
                    ->where('status', '!=', GroupStatus::Cancelled->value))
                ->with('group:id,name,contact_name')
                ->first();

            if ($duplicate) {
                $fail("Bu TC bu turda zaten kayıtlı ({$duplicate->group?->name}).");
            }
        };
    }

    /**
     * Doğrulanmış veriyi yazar.
     *
     * @param  array<string, mixed>  $data
     * @return array{group: TourGroup, released: bool}
     */
    public function save(array $data, User $by, ?TourGroup $group = null, ?ReservationRequest $request = null): array
    {
        $departure = TourDeparture::query()->withSeatStats()->findOrFail($data['tour_departure_id']);
        $leftBefore = $departure->seats_left;
        $hadVehicle = (bool) $group?->departure_vehicle_id;
        $isNew = $group === null;

        $rows = collect($data['passengers'])->values();
        $count = $rows->count();
        $price = $departure->effective_price;

        $total = filled($data['total_price'] ?? null)
            ? (float) $data['total_price']
            : ($price !== null ? $price * $count : null);

        $first = $rows->first();

        $result = DB::transaction(function () use ($data, $by, $group, $request, $rows, $total, $first) {
            $attributes = [
                'tour_departure_id' => (int) $data['tour_departure_id'],
                'status' => $data['status'],
                'total_price' => $total,
                'paid_amount' => filled($data['paid_amount'] ?? null) ? (float) $data['paid_amount'] : 0,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ];

            if (filled($data['name'] ?? null)) {
                $attributes['name'] = trim((string) $data['name']);
            }

            if ($group) {
                $group->fill($attributes)->save();
            } else {
                $group = TourGroup::create($attributes + [
                    'contact_name' => trim(($first['first_name'] ?? '').' '.($first['last_name'] ?? '')),
                    'contact_phone' => $first['phone'] ?? null,
                    'reservation_request_id' => $request?->getKey(),
                    // Kayıt linkinden gelen talep: grubu getiren personel (link komisyonu buna yazılır).
                    'referral_link_id' => $request?->referral_link_id,
                    'referred_by' => $request?->referred_by,
                    'created_by' => $by->getKey(),
                ]);
            }

            $keep = [];

            foreach ($rows as $index => $row) {
                $values = [
                    'first_name' => (string) $row['first_name'],
                    'last_name' => (string) $row['last_name'],
                    'phone' => filled($row['phone'] ?? null) ? trim((string) $row['phone']) : null,
                    'pickup_point' => filled($row['pickup_point'] ?? null) ? trim((string) $row['pickup_point']) : null,
                    // Doğum tarihi girildiyse yaş ondan hesaplanır; eski kayıtlardaki elle yaş korunur.
                    'birth_date' => $birth = BirthDate::toDate($row['birth_date'] ?? null),
                    'age' => $birth === null && filled($row['age'] ?? null) ? (int) $row['age'] : null,
                    'gender' => filled($row['gender'] ?? null) ? $row['gender'] : null,
                    'notes' => filled($row['notes'] ?? null) ? trim((string) $row['notes']) : null,
                    'is_foreign' => (bool) ($row['is_foreign'] ?? false),
                    'tc_no' => $row['tc_no'] ?? null,
                    'passport_no' => $row['passport_no'] ?? null,
                    'sort_order' => $index + 1,
                ];

                $passenger = ! empty($row['id']) ? $group->passengers()->whereKey($row['id'])->first() : null;

                if ($passenger) {
                    $passenger->fill($values)->save();
                } else {
                    $passenger = $group->passengers()->make($values);
                    $passenger->save();
                }

                $keep[] = $passenger->getKey();
            }

            $group->passengers()->whereNotIn('id', $keep)->get()->each->delete();

            $released = $group->refreshPassengerCount();

            if ($request) {
                $request->forceFill(['status' => ReservationRequest::STATUS_RESERVED])->save();
            }

            return ['group' => $group->fresh(['vehicle', 'departure']), 'released' => $released];
        });

        if ($result['released'] || ($hadVehicle && ! $result['group']->departure_vehicle_id && $result['group']->status->holdsSeats())) {
            Notify::groupReleased($result['group'], $by);
        }

        if ($isNew) {
            Notify::groupCreated($result['group'], $by);
        }

        if ($result['group']->status->holdsSeats()) {
            Notify::seatChange($departure, $leftBefore, $by);
        }

        return $result;
    }
}
