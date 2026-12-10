<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appeal extends Model
{
    protected $fillable = [
        'penalty_id',
        'penalty_member_id',
        'appellant_id',
        'reason',
        'status',
        'reviewer_id',
        'reviewer_note',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function penalty(): BelongsTo
    {
        return $this->belongsTo(Penalty::class);
    }

    /** Khác null = khiếu nại của thành viên liên đới (chỉ hoàn riêng họ); null = của NV chính. */
    public function member(): BelongsTo
    {
        return $this->belongsTo(PenaltyMember::class, 'penalty_member_id');
    }

    public function appellant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appellant_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public static function windowHours(): int
    {
        return max(1, (int) config('appeals.window_hours', 48));
    }

    /** Phiếu còn trong thời hạn khiếu nại (approved_at + window_hours >= now). */
    public static function isWithinWindow(Penalty $penalty): bool
    {
        $at = $penalty->approved_at ?? $penalty->created_at;

        return $at !== null && $at->copy()->addHours(static::windowHours())->greaterThanOrEqualTo(now());
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Đóng (rejected + ghi chú hệ thống) mọi khiếu nại đang chờ của 1 phiếu phạt — dùng khi phiếu bị thu hồi.
     * $refundedMemberIds: id penalty_members vừa được hoàn trong đợt thu hồi (khiếu nại của họ -> accepted).
     * Gọi TRONG transaction đã khoá phiếu. Trả về các khiếu nại vừa đóng để gọi nơi thông báo sau commit.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Appeal>
     */
    public static function closePendingForPenalty(int $penaltyId, string $note, ?int $exceptId = null, array $refundedMemberIds = [])
    {
        $query = static::where('penalty_id', $penaltyId)->where('status', 'pending')->lockForUpdate();
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        $closed = $query->get();
        foreach ($closed as $appeal) {
            // Khiếu nại liên đới của người đã được hoàn điểm trong đợt thu hồi này -> coi như được chấp nhận
            $refunded = $appeal->penalty_member_id && in_array((int) $appeal->penalty_member_id, $refundedMemberIds, true);
            $appeal->update([
                'status'        => $refunded ? 'accepted' : 'rejected',
                'reviewer_id'   => null,
                'reviewed_at'   => now(),
                'reviewer_note' => $refunded ? 'Hệ thống: phiếu đã thu hồi, điểm đã được hoàn.' : $note,
            ]);
        }

        return $closed;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending'  => 'Chờ xét',
            'accepted' => 'Chấp nhận',
            'rejected' => 'Từ chối',
            default    => $this->status,
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'pending'  => 'badge-warning',
            'accepted' => 'badge-success',
            'rejected' => 'badge-danger',
            default    => 'badge-neutral',
        };
    }
}
