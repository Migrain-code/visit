<?php

namespace App\Support\Notifications;

use App\Models\User;

/**
 * Panelin gönderdiği bildirim türleri.
 *
 * Her bildirim panelde "Bildirimler" listesine yazılır; kişi "Hesabım"dan hangi türlerin
 * TELEFONA (push) da gelmesini istediğini seçer. Kilit ekranında görünen metin hiçbir
 * zaman ad, telefon ya da TC içermez: yalnız tur adı ve sayılar.
 */
enum NotificationType: string
{
    case RequestReceived = 'request.received';
    case ApplicationReceived = 'application.received';
    case RequestAssigned = 'request.assigned';
    case GuideAssigned = 'guide.assigned';
    case DepartureReminder = 'tour.reminder';
    case PassengersWaiting = 'allocation.waiting';
    case GroupReleased = 'group.released';
    case GroupsPlaced = 'groups.placed';
    case TourFilled = 'tour.filled';
    case CommissionWritten = 'commission.written';
    case RequestOverdue = 'request.overdue';
    case GroupCreated = 'group.created';
    case GroupsUnpaid = 'groups.unpaid';
    case DailySummary = 'daily.summary';
    case Test = 'test';

    public function label(): string
    {
        return match ($this) {
            self::RequestReceived => 'Yeni katılım talebi',
            self::ApplicationReceived => 'Yeni iş başvurusu',
            self::RequestAssigned => 'Talep bana atandı',
            self::GuideAssigned => 'Rehber olarak atandım',
            self::DepartureReminder => 'Kalkıştan önceki akşam hatırlatma',
            self::PassengersWaiting => 'Kalkış yaklaşırken araçsız yolcu',
            self::GroupReleased => 'Grup araca sığmadı, araçtan çıktı',
            self::GroupsPlaced => 'Girdiğim gruplar araca yerleşti',
            self::TourFilled => 'Tur doldu / kontenjan aşıldı',
            self::CommissionWritten => 'Bana komisyon yazıldı',
            self::RequestOverdue => '24 saattir aranmamış talep',
            self::GroupCreated => 'Yeni grup kaydı',
            self::GroupsUnpaid => 'Ödemesi eksik grup',
            self::DailySummary => 'Günlük özet',
            self::Test => 'Deneme bildirimi',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::RequestReceived => 'Siteden "Katılmak istiyorum" formu gelince.',
            self::ApplicationReceived => 'Ekibe katıl formundan başvuru gelince.',
            self::RequestAssigned => 'Bir talebi takip etmen için sana verildiğinde.',
            self::GuideAssigned => 'Bir turda ya da araçta rehber yazıldığında.',
            self::DepartureReminder => 'Rehberi olduğun tur ertesi gün kalkıyorsa, akşam 20:00\'de.',
            self::PassengersWaiting => 'Kalkışa 48 saatten az kala bölünmeden yerleşemeyen grup varsa.',
            self::GroupReleased => 'Bir grup büyüdüğü için bulunduğu araca sığmayınca.',
            self::GroupsPlaced => 'Senin girdiğin gruplar bir araca yerleşince.',
            self::TourFilled => 'Bir turun boş koltuğu bitince ya da kontenjan aşılınca.',
            self::CommissionWritten => 'Bir tur için adına komisyon yazılınca ya da değişince.',
            self::RequestOverdue => 'Bir talep 24 saattir "Yeni" listesinde bekliyorsa. Talep başına bir kez, 09:00–21:00 arası.',
            self::GroupCreated => 'Başka bir personel tura grup kaydı girince.',
            self::GroupsUnpaid => 'Kalkışa 3 gün kala her sabah 10:00\'da, ödemesi tamamlanmamış grup varsa.',
            self::DailySummary => 'Her sabah 08:30\'da: dünkü talepler ve kayıtlar, bekleyen işler, bu haftanın turları.',
            self::Test => 'Bildirimlerin çalıştığını denemek için.',
        };
    }

    /** Bu türü alabilecek kişiler (tercih ekranında yalnız bunlar gösterilir). */
    public function relevantFor(User $user): bool
    {
        return match ($this) {
            self::RequestReceived, self::ApplicationReceived, self::RequestOverdue => $user->managesRequests(),
            self::PassengersWaiting, self::GroupReleased => $user->managesOperations(),
            self::TourFilled => $user->managesTours(),
            self::GroupsPlaced, self::GroupsUnpaid => $user->registersGroups(),
            self::GroupCreated => $user->managesGroups(),
            self::DailySummary => $user->viewsReports(),
            self::Test => false,
            default => true,
        };
    }

    /** Panel ikonu (resources/views/components/panel/icon.blade.php). */
    public function icon(): string
    {
        return match ($this) {
            self::RequestReceived, self::RequestAssigned => 'inbox',
            self::ApplicationReceived => 'briefcase',
            self::GuideAssigned, self::DepartureReminder => 'flag',
            self::PassengersWaiting, self::GroupReleased => 'alert',
            self::GroupsPlaced => 'bus',
            self::TourFilled => 'users',
            self::CommissionWritten => 'wallet',
            self::RequestOverdue => 'phone',
            self::GroupCreated => 'user-plus',
            self::GroupsUnpaid => 'cash',
            self::DailySummary => 'list',
            self::Test => 'bell',
        };
    }

    /** @return array<int, self> */
    public static function preferable(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->relevantFor($user)));
    }
}
