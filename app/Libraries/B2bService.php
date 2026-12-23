<?php

namespace App\Libraries;

use App\Models\B2bProfileModel;
use CodeIgniter\Cache\CacheInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use InvalidArgumentException;
use Throwable;

/**
 * Handles B2B profile submission, resubmission, Guest email OTP verification,
 * and Super Admin review transitions.
 */
class B2bService
{
    private const OTP_TTL_SECONDS = 900; // 15 minutes
    private const OTP_MAX_ERRORS  = 5;

    private BaseConnection $db;
    private CacheInterface $cache;

    public function __construct(?BaseConnection $db = null, ?CacheInterface $cache = null)
    {
        $this->db    = $db ?? Database::connect();
        $this->cache = $cache ?? Services::cache();
    }

    /**
     * Create a new B2B profile (starts in PENDING).
     *
     * @param array<string, string> $input
     */
    public function submitProfile(?int $userId, array $input, string $privateDocumentRelativePath): int
    {
        $this->validateProfileFields($input);

        if (trim($privateDocumentRelativePath) === '') {
            throw new InvalidArgumentException('Vui lòng tải lên giấy tờ cơ sở kinh doanh.');
        }

        $this->db->table('b2b_profiles')->insert([
            'user_id'          => $userId,
            'business_name'    => mb_substr(trim($input['business_name']), 0, 180),
            'tax_code'         => mb_substr(trim($input['tax_code']), 0, 40),
            'business_type'    => mb_substr(trim($input['business_type']), 0, 80),
            'business_address' => mb_substr(trim($input['business_address']), 0, 500),
            'contact_name'     => mb_substr(trim($input['contact_name']), 0, 150),
            'email'            => mb_strtolower(trim($input['email'])),
            'phone'            => mb_substr(trim($input['phone']), 0, 20),
            'document_url'     => $privateDocumentRelativePath,
            'status'           => B2bProfileModel::STATUS_PENDING,
            'reviewed_by'      => null,
            'reviewed_at'      => null,
            'review_note'      => null,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * Resubmit a NEED_MORE_INFO profile back to PENDING.
     *
     * @param array<string, string> $input
     */
    public function resubmitProfile(int $profileId, array $input, ?string $newDocumentPath = null): void
    {
        $profile = $this->db->table('b2b_profiles')->where('id', $profileId)->get()->getRowArray();
        if (! is_array($profile)) {
            throw new InvalidArgumentException('Không tìm thấy hồ sơ B2B.');
        }

        if ($profile['status'] !== B2bProfileModel::STATUS_NEED_MORE_INFO) {
            throw new InvalidArgumentException('Chỉ hồ sơ ở trạng thái Cần bổ sung mới được chỉnh sửa và gửi lại.');
        }

        $this->validateProfileFields($input);

        $update = [
            'business_name'    => mb_substr(trim($input['business_name']), 0, 180),
            'tax_code'         => mb_substr(trim($input['tax_code']), 0, 40),
            'business_type'    => mb_substr(trim($input['business_type']), 0, 80),
            'business_address' => mb_substr(trim($input['business_address']), 0, 500),
            'contact_name'     => mb_substr(trim($input['contact_name']), 0, 150),
            'email'            => mb_strtolower(trim($input['email'])),
            'phone'            => mb_substr(trim($input['phone']), 0, 20),
            'status'           => B2bProfileModel::STATUS_PENDING,
        ];

        if ($newDocumentPath !== null && $newDocumentPath !== '') {
            $update['document_url'] = $newDocumentPath;
        }

        $this->db->table('b2b_profiles')->where('id', $profileId)->update($update);
    }

    /**
     * Super Admin reviews a B2B profile into one of the four valid statuses.
     */
    public function reviewProfile(int $profileId, int $reviewerId, string $status, string $note = ''): void
    {
        if (! in_array($status, B2bProfileModel::VALID_STATUSES, true)) {
            throw new InvalidArgumentException('Trạng thái xét duyệt B2B không hợp lệ.');
        }

        $profile = $this->db->table('b2b_profiles')->where('id', $profileId)->get()->getRowArray();
        if (! is_array($profile)) {
            throw new InvalidArgumentException('Không tìm thấy hồ sơ B2B.');
        }

        $cleanNote = trim($note);
        if (in_array($status, [B2bProfileModel::STATUS_NEED_MORE_INFO, B2bProfileModel::STATUS_REJECTED], true) && $cleanNote === '') {
            throw new InvalidArgumentException('Vui lòng nhập ghi chú lý do khi yêu cầu bổ sung hoặc từ chối.');
        }

        $this->db->table('b2b_profiles')->where('id', $profileId)->update([
            'status'      => $status,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_note' => $cleanNote !== '' ? mb_substr($cleanNote, 0, 500) : null,
        ]);

        $this->sendReviewNotification((string) $profile['email'], $profileId, $status, $cleanNote);
    }

    /**
     * Issue a 6-digit OTP for a Guest B2B profile and send it via SMTP.
     */
    public function sendGuestOtp(int $profileId, string $email): ?string
    {
        $cleanEmail = mb_strtolower(trim($email));
        $profile    = $this->db->table('b2b_profiles')->where('id', $profileId)->get()->getRowArray();

        if (! is_array($profile) || $profile['user_id'] !== null) {
            return null;
        }

        if (mb_strtolower((string) $profile['email']) !== $cleanEmail) {
            return null;
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->cache->save($this->otpCacheKey($profileId, $cleanEmail), [
            'hash'     => password_hash($otp, PASSWORD_DEFAULT),
            'attempts' => 0,
        ], self::OTP_TTL_SECONDS);

        $this->sendOtpEmail($cleanEmail, $profileId, $otp);

        return ENVIRONMENT === 'testing' ? $otp : null;
    }

    /**
     * Verify a Guest OTP against the cached hash.
     */
    public function verifyGuestOtp(int $profileId, string $email, string $otp): bool
    {
        $cleanEmail = mb_strtolower(trim($email));
        $cacheKey   = $this->otpCacheKey($profileId, $cleanEmail);
        $record     = $this->cache->get($cacheKey);

        if (! is_array($record) || ! isset($record['hash'])) {
            return false;
        }

        $attempts = (int) ($record['attempts'] ?? 0);
        if ($attempts >= self::OTP_MAX_ERRORS) {
            return false;
        }

        if (! password_verify(trim($otp), (string) $record['hash'])) {
            $record['attempts'] = $attempts + 1;
            $this->cache->save($cacheKey, $record, self::OTP_TTL_SECONDS);

            return false;
        }

        $this->cache->delete($cacheKey);

        return true;
    }

    private function otpCacheKey(int $profileId, string $email): string
    {
        return 'b2b_guest_otp_' . $profileId . '_' . md5($email);
    }

    /**
     * @param array<string, string> $input
     */
    private function validateProfileFields(array $input): void
    {
        $required = [
            'business_name'    => 'Tên cơ sở kinh doanh',
            'tax_code'         => 'Mã số thuế / ĐKKD',
            'business_type'    => 'Loại hình kinh doanh',
            'business_address' => 'Địa chỉ kinh doanh',
            'contact_name'     => 'Người liên hệ',
            'email'            => 'Email',
            'phone'            => 'Số điện thoại',
        ];

        foreach ($required as $field => $label) {
            if (trim((string) ($input[$field] ?? '')) === '') {
                throw new InvalidArgumentException("Vui lòng nhập {$label}.");
            }
        }

        if (! filter_var(trim($input['email']), FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Địa chỉ email không hợp lệ.');
        }
    }

    private function sendOtpEmail(string $toEmail, int $profileId, string $otp): void
    {
        try {
            $email = Services::email();
            $email->setTo($toEmail);
            $email->setSubject("[AquaFish] Mã xác minh hồ sơ B2B #{$profileId}");
            $email->setMessage(
                "Mã xác minh hồ sơ B2B #{$profileId} của bạn là: {$otp}\n"
                . "Mã có hiệu lực trong 15 phút. Vui lòng không chia sẻ mã này cho người khác."
            );
            $email->send(false);
        } catch (Throwable $exception) {
            log_message('warning', 'Không thể gửi email OTP B2B: {msg}', ['msg' => $exception->getMessage()]);
        }
    }

    private function sendReviewNotification(string $toEmail, int $profileId, string $status, string $note): void
    {
        try {
            $email = Services::email();
            $email->setTo($toEmail);
            $email->setSubject("[AquaFish] Cập nhật trạng thái hồ sơ B2B #{$profileId}");
            $body = "Hồ sơ B2B #{$profileId} đã được cập nhật sang trạng thái: {$status}.";
            if ($note !== '') {
                $body .= "\nGhi chú: {$note}";
            }
            $email->setMessage($body);
            $email->send(false);
        } catch (Throwable $exception) {
            log_message('warning', 'Không thể gửi email thông báo duyệt B2B: {msg}', ['msg' => $exception->getMessage()]);
        }
    }
}
