<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use App\Shared\Data\AccessPolicyInterface;
use App\Shared\Services\AuthorizationService;
use Yiisoft\User\CurrentUser;

final readonly class TariffPolicy implements AccessPolicyInterface
{
    public const GROUP = 'ENERGY_TARIFF';

    public function __construct(
        private CurrentUser $currentUser,
        private AuthorizationService $authorization,
    ) {}

    public function canAccess(): bool
    {
        $id = $this->currentUser->getId();

        return !$this->currentUser->isGuest() && $id !== null && $id !== ''
            && $this->authorization->userHasPermission($id, self::GROUP, self::GROUP . '_ACCESS');
    }
}
