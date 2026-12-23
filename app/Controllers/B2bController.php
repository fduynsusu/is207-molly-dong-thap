<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\B2bEligibilityService;
use App\Libraries\B2bService;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;

/**
 * Public/Customer B2B profile submission, Guest email OTP verification,
 * private document access for owners, and wholesale eligibility check.
 */
class B2bController extends BaseController
{
    private const ALLOWED_DOC_EXT  = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    private const ALLOWED_DOC_MIME = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];
    private const MAX_DOC_BYTES = 5242880; // 5 MB

    public function registerForm(): string
    {
        return view('b2b/register', [
            'user' => (new AuthService())->currentUser(),
        ]);
    }

    public function submit(): RedirectResponse
    {
        $auth   = new AuthService();
        $user   = $auth->currentUser();
        $userId = ($user !== null && ($user['role'] ?? '') === UserModel::ROLE_CUSTOMER)
            ? (int) $user['id']
            : null;

        try {
            $docPath = $this->storePrivateDocument('document');
            if ($docPath === null) {
                return redirect()->back()->withInput()->with('error', 'Vui lòng tải lên tệp giấy tờ hợp lệ (PDF, JPG, PNG, WEBP tối đa 5MB).');
            }

            $profileId = (new B2bService())->submitProfile($userId, $this->extractProfileInput(), $docPath);

            $msg = "Đã gửi hồ sơ B2B #{$profileId} thành công (trạng thái: PENDING).";
            if ($userId !== null) {
                return redirect()->to('/b2b/my-profiles')->with('success', $msg);
            }

            return redirect()->to('/b2b/verify?profile_id=' . $profileId)->with('success', $msg);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function myProfiles(): ResponseInterface|string
    {
        $auth = new AuthService();
        $user = $auth->currentUser();
        if ($user === null || ($user['role'] ?? '') !== UserModel::ROLE_CUSTOMER) {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                'message' => 'Chỉ tài khoản Customer mới có danh sách hồ sơ B2B gắn tài khoản.',
            ]));
        }

        $profiles = Database::connect()->table('b2b_profiles')
            ->where('user_id', (int) $user['id'])
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        return view('b2b/my_profiles', [
            'user'     => $user,
            'profiles' => $profiles,
        ]);
    }

    public function guestVerifyForm(): string
    {
        $profileId   = (int) ($this->request->getGet('profile_id') ?? 0);
        $verifiedMap = session()->get(B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY);
        $verified    = null;

        if ($profileId > 0 && is_array($verifiedMap) && isset($verifiedMap[$profileId])) {
            $verified = Database::connect()->table('b2b_profiles')
                ->where(['id' => $profileId, 'user_id' => null])
                ->get()
                ->getRowArray();
        }

        return view('b2b/verify', [
            'profileId'       => $profileId,
            'verifiedProfile' => $verified,
        ]);
    }

    public function sendGuestOtp(): RedirectResponse
    {
        $profileId = (int) $this->request->getPost('profile_id');
        $email     = trim((string) $this->request->getPost('email'));

        if ($profileId <= 0 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->withInput()->with('error', 'Vui lòng nhập mã hồ sơ và email hợp lệ.');
        }

        (new B2bService())->sendGuestOtp($profileId, $email);

        return redirect()->to('/b2b/verify?profile_id=' . $profileId)
            ->with('success', 'Nếu mã hồ sơ và email khớp với hồ sơ Guest đã đăng ký, mã OTP đã được gửi qua email.');
    }

    public function verifyGuestOtp(): RedirectResponse
    {
        $profileId = (int) $this->request->getPost('profile_id');
        $email     = mb_strtolower(trim((string) $this->request->getPost('email')));
        $otp       = trim((string) $this->request->getPost('otp'));

        if (! (new B2bService())->verifyGuestOtp($profileId, $email, $otp)) {
            return redirect()->back()->withInput()->with('error', 'Mã OTP không đúng hoặc đã hết hạn.');
        }

        $verifiedMap              = session()->get(B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY);
        $verifiedMap              = is_array($verifiedMap) ? $verifiedMap : [];
        $verifiedMap[$profileId]  = $email;
        session()->set(B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY, $verifiedMap);

        return redirect()->to('/b2b/verify?profile_id=' . $profileId)
            ->with('success', "Đã xác minh email cho hồ sơ B2B #{$profileId}.");
    }

    public function resubmit(int $id): ResponseInterface|RedirectResponse
    {
        $profile = Database::connect()->table('b2b_profiles')->where('id', $id)->get()->getRowArray();
        if (! is_array($profile) || ! $this->isAuthorizedOwner($profile)) {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                'message' => 'Bạn không có quyền chỉnh sửa hồ sơ B2B này.',
            ]));
        }

        try {
            $newDoc = $this->storePrivateDocument('document', false);
            (new B2bService())->resubmitProfile($id, $this->extractProfileInput(), $newDoc);

            $redirectUrl = $profile['user_id'] !== null ? '/b2b/my-profiles' : '/b2b/verify?profile_id=' . $id;

            return redirect()->to($redirectUrl)->with('success', "Đã bổ sung và gửi lại hồ sơ B2B #{$id}.");
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function downloadDocument(int $id): ResponseInterface
    {
        $profile = Database::connect()->table('b2b_profiles')->where('id', $id)->get()->getRowArray();
        if (! is_array($profile) || ! $this->isAuthorizedOwner($profile)) {
            return $this->response->setStatusCode(403)->setBody('Tài liệu hồ sơ B2B không công khai.');
        }

        return $this->servePrivateDocument((string) $profile['document_url']);
    }

    public function checkEligibility(): ResponseInterface
    {
        $profileId = (int) $this->request->getPost('b2b_profile_id');
        $result    = (new B2bEligibilityService())->checkSessionEligibility($profileId);

        $statusCode = $result['eligible'] ? 200 : 403;

        return $this->response->setStatusCode($statusCode)->setJSON([
            'eligible'       => $result['eligible'],
            'b2b_profile_id' => $profileId,
            'status'         => $result['profile']['status'] ?? null,
            'reason'         => $result['reason'],
        ]);
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function isAuthorizedOwner(array $profile): bool
    {
        $auth = new AuthService();
        $user = $auth->currentUser();

        if ($auth->isSuperAdmin()) {
            return true;
        }

        if ($profile['user_id'] !== null) {
            return $user !== null
                && ($user['role'] ?? '') === UserModel::ROLE_CUSTOMER
                && (int) $profile['user_id'] === (int) $user['id'];
        }

        if ($user !== null) {
            return false;
        }

        $verifiedMap = session()->get(B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY);
        $profileId   = (int) $profile['id'];
        if (! is_array($verifiedMap) || ! isset($verifiedMap[$profileId])) {
            return false;
        }

        return mb_strtolower((string) $verifiedMap[$profileId]) === mb_strtolower((string) $profile['email']);
    }

    private function storePrivateDocument(string $fieldName, bool $required = true): ?string
    {
        $file = $this->request->getFile($fieldName);
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            if ($required) {
                throw new InvalidArgumentException('Vui lòng tải lên tệp giấy tờ đăng ký kinh doanh.');
            }

            return null;
        }

        if (! $file->isValid() || $file->hasMoved()) {
            throw new InvalidArgumentException('Tệp giấy tờ tải lên không hợp lệ.');
        }

        if ($file->getSize() > self::MAX_DOC_BYTES) {
            throw new InvalidArgumentException('Kích thước tệp giấy tờ tối đa 5MB.');
        }

        $ext  = mb_strtolower((string) $file->getClientExtension());
        $mime = mb_strtolower((string) $file->getMimeType());
        if (! in_array($ext, self::ALLOWED_DOC_EXT, true) || ! in_array($mime, self::ALLOWED_DOC_MIME, true)) {
            throw new InvalidArgumentException('Chỉ chấp nhận tệp PDF, JPG, PNG hoặc WEBP.');
        }

        $targetDir = WRITEPATH . 'uploads/b2b';
        if (! is_dir($targetDir) && ! mkdir($targetDir, 0775, true) && ! is_dir($targetDir)) {
            throw new InvalidArgumentException('Không thể tạo thư mục lưu trữ hồ sơ riêng tư.');
        }

        $newName = sprintf('b2b_%s.%s', bin2hex(random_bytes(10)), $ext);
        $file->move($targetDir, $newName);

        return 'private/b2b/' . $newName;
    }

    private function servePrivateDocument(string $relativePath): ResponseInterface
    {
        if (! str_starts_with($relativePath, 'private/b2b/')) {
            return $this->response->setStatusCode(404)->setBody('Document not found.');
        }

        $filename = basename($relativePath);
        $fullPath = WRITEPATH . 'uploads/b2b/' . $filename;
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('Document not found.');
        }

        return $this->response->download($fullPath, null)->setFileName($filename);
    }

    /**
     * @return array<string, string>
     */
    private function extractProfileInput(): array
    {
        return [
            'business_name'    => (string) $this->request->getPost('business_name'),
            'tax_code'         => (string) $this->request->getPost('tax_code'),
            'business_type'    => (string) $this->request->getPost('business_type'),
            'business_address' => (string) $this->request->getPost('business_address'),
            'contact_name'     => (string) $this->request->getPost('contact_name'),
            'email'            => (string) $this->request->getPost('email'),
            'phone'            => (string) $this->request->getPost('phone'),
        ];
    }
}
