<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Log\LogPresenter;
use App\Core\Notification\NotificationEntity;
use App\Core\Notification\NotificationPresenter;
use App\Core\Permission\PermissionPresenter;
use App\Core\PermissionGroup\PermissionGroupPresenter;
use App\Core\Role\RolePresenter;
use App\Core\User\UserEntity;
use App\Core\User\UserPresenter;
use App\Energy\Catalog\CatalogPresenter;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogPresenter;
use App\Mes\Task\TaskEntity;
use App\Mes\Task\TaskPresenter;
use App\Shared\Helpers\AppTime;
use Codeception\Test\Unit;

final class AppTimeTest extends Unit
{
    public function testTheSameDailyScheduleUsesDifferentOffsetsInWinterAndSummer(): void
    {
        self::assertSame('27/12/2026 07:15', AppTime::formatLocal('2026-12-27 06:15:00'));
        self::assertSame('01/07/2026 07:15', AppTime::formatLocal('2026-07-01 05:15:00'));
        self::assertSame('-', AppTime::formatLocal(null));
    }

    public function testLocalDaysCanBeShorterOrLongerThanTwentyFourHours(): void
    {
        self::assertSame(['2026-03-28 23:00:00', '2026-03-29 22:00:00'], AppTime::utcRangeForDay('2026-03-29'));
        self::assertSame(['2026-10-24 22:00:00', '2026-10-25 23:00:00'], AppTime::utcRangeForDay('2026-10-25'));
    }

    public function testPresentersConvertAccountAndAuditTimesIncludingDayChanges(): void
    {
        $row = ['created_at' => '2026-12-31 23:15:07', 'updated_at' => '2027-01-01 15:47:32'];
        foreach ([new RolePresenter($row), new PermissionPresenter($row), new PermissionGroupPresenter($row)] as $presenter) {
            self::assertSame('01/01/2027 00:15', $presenter->createdAt());
            self::assertSame('01/01/2027 16:47', $presenter->updatedAt());
        }

        $user = new UserPresenter(new UserEntity(lastLoginAt: $row['created_at'], passwordChangedAt: $row['updated_at']));
        self::assertSame('01/01/2027 00:15', $user->lastLoginAt());
        self::assertSame('01/01/2027 16:47', $user->passwordChangedAt());
        self::assertSame('Mai', $user->passwordExpiresAt());

        $log = new LogPresenter($row + ['entity_created_at' => $row['created_at'], 'entity_updated_at' => $row['updated_at']]);
        self::assertSame('01/01/2027 00:15:07', $log->createdAt());
        self::assertSame('01/01/2027 00:15:07', $log->entityCreatedAt());
        self::assertSame('01/01/2027 16:47:32', $log->entityUpdatedAt());
        $notification = new NotificationEntity(createdAt: $row['created_at']);
        self::assertSame('01/01/2027 00:15:07', (new NotificationPresenter($notification))->createdAt());
        self::assertSame('01/01/2027 00:15:07', (new NotificationPresenter($row))->createdAt());
    }

    public function testTaskDatesAndCatalogEditionsStayOnTheirOriginalDay(): void
    {
        $task = new TaskPresenter(new TaskEntity(
            startDate: '2026-12-31',
            endDate: '2027-01-02',
            createdAt: '2026-12-31 23:15:00',
        ));
        self::assertSame('31/12/2026', $task->startDate());
        self::assertSame('02/01/2027', $task->endDate());
        self::assertSame('01/01/2027 00:15', $task->createdAt());

        $catalog = new CatalogPresenter([
            'edition_date' => '2026-12-31',
            'created_at' => '2026-12-31 23:15:00',
            'file_name' => 'catalog.xml',
            'file_sha256' => str_repeat('a', 64),
        ]);
        self::assertSame('31/12/2026', $catalog->toDetailArray()['edition_date']);
        self::assertSame('01/01/2027 00:15:00', $catalog->importedAt());
    }

    public function testRunningImportsDoNotInventAFinishTime(): void
    {
        $log = new ImportLogPresenter([
            'status' => ImportLogEntity::RUNNING,
            'started_at' => '2026-12-27 06:15:00',
            'finished_at' => null,
        ]);
        self::assertSame('27/12/2026 07:15:00', $log->startedAt());
        self::assertSame('–', $log->toDetailArray()['finished_at']);
    }
}
