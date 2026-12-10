<?php

namespace App\Services\Hr\Accounts;

use RuntimeException;

/** Thao tác tài khoản bị từ chối vì lý do nghiệp vụ (thông điệp tiếng Việt hiển thị cho người dùng). */
class AccountActionException extends RuntimeException
{
}
