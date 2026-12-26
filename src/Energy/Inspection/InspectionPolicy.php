<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Shared\Data\AccessPolicyInterface;
use App\Shared\Services\AuthorizationService;
use Yiisoft\User\CurrentUser;

final readonly class InspectionPolicy implements AccessPolicyInterface
{
    public const GROUP = 'ENERGY_INSPECTION';

    public function __construct(
        private CurrentUser $currentUser,
        private AuthorizationService $authorization,
    ) {}

    public function canAccess(): bool
    {
        return $this->can('ACCESS');
    }

    public function canView(): bool
    {
        return $this->canAccess() && $this->can('VIEW_ALL');
    }

    private function can(string $action): bool
    {
        $id = $this->currentUser->getId();

        return !$this->currentUser->isGuest() && $id !== null && $id !== ''
            && $this->authorization->userHasPermission($id, self::GROUP, self::GROUP . '_' . $action);
    }
}
