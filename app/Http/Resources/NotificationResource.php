<?php

namespace App\Http\Resources;

use App\Notifications\ApprovalNeeded;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * Halaman web (slug) => layar di aplikasi Android.
     *
     * @var array<string, string>
     */
    private const SCREENS = [
        'kotak-approval' => 'approvals',
        'pengajuan' => 'requests',
        'lembur' => 'overtime',
        'reimbursement' => 'reimbursements',
        'slip-gaji' => 'payslips',
        'pengumuman' => 'announcements',
        'kunjungan' => 'visits',
        'absensi' => 'attendance',
        'tiket-perbaikan' => 'repairs',
        'kasbon' => 'loans',
        'purchase' => 'purchases',
        'penilaian-kinerja' => 'reviews',
        'penilaian-360-saya' => 'review360',
        'pantauan-sales' => 'sales',
        'surat-hr' => 'records',
        'kontrak-kerja' => 'contracts',
        'karyawan-keluar' => 'resignation',
        'bon-atk' => 'stationery',
        'peminjaman-inventaris' => 'inventory-loans',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $url = $this->data['actions'][0]['url'] ?? null;

        return [
            'id' => $this->id,
            'title' => (string) ($this->data['title'] ?? ''),
            'body' => $this->data['body'] ?? null,
            'status' => $this->data['status'] ?? null,
            'screen' => $this->screen($url),
            'url' => $url,
            'is_read' => $this->read_at !== null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function screen(?string $url): ?string
    {
        if ($this->type === ApprovalNeeded::class) {
            return 'approvals';
        }

        $slug = explode('/', trim((string) parse_url((string) $url, PHP_URL_PATH), '/'))[0];

        return self::SCREENS[$slug] ?? null;
    }
}
