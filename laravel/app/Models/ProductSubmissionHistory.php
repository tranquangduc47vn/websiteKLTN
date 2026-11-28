<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử duyệt nội dung sản phẩm (append-only).
 *
 * @property int $id
 * @property int $product_id
 * @property string $event_type
 * @property string|null $status_from
 * @property string|null $status_to
 * @property int|null $admin_id
 * @property string|null $note
 */
class ProductSubmissionHistory extends BaseModel
{
    public const EVENT_DRAFT_SAVED = 'draft_saved';

    public const EVENT_SUBMITTED = 'submitted';

    public const EVENT_RESUBMITTED = 'resubmitted';

    public const EVENT_APPROVED = 'approved';

    public const EVENT_REJECTED = 'rejected';

    public const EVENT_PUBLISHED = 'published';

    protected $table = 'product_submission_history';

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'event_type',
        'status_from',
        'status_to',
        'admin_id',
        'note',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'product_id' => 'int',
            'admin_id' => 'int',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public static function eventLabel(string $eventType): string
    {
        return match ($eventType) {
            self::EVENT_DRAFT_SAVED => 'Lưu bản nháp',
            self::EVENT_SUBMITTED => 'Gửi duyệt nội dung',
            self::EVENT_RESUBMITTED => 'Gửi lại duyệt',
            self::EVENT_APPROVED => 'Chấp nhận nội dung',
            self::EVENT_REJECTED => 'Từ chối nội dung',
            self::EVENT_PUBLISHED => 'Công khai sản phẩm',
            default => $eventType,
        };
    }

    /** Giờ hiển thị admin (Asia/Ho_Chi_Minh). */
    public function displayCreatedAt(): ?string
    {
        if ($this->created_at === null) {
            return null;
        }

        return $this->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i');
    }

    /** Ghi chú bổ sung (ẩn mô tả trùng với nhãn sự kiện). */
    public function displayNote(): ?string
    {
        $note = trim((string) ($this->note ?? ''));
        if ($note === '') {
            return null;
        }

        $redundant = [
            self::EVENT_DRAFT_SAVED => ['Tạo bản nháp', 'Lưu bản nháp'],
        ];
        foreach ($redundant[$this->event_type] ?? [] as $skip) {
            if (strcasecmp($note, $skip) === 0) {
                return null;
            }
        }

        return $note;
    }
}