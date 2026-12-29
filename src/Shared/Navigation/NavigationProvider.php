<?php

declare(strict_types=1);

namespace App\Shared\Navigation;

use App\Core\PermissionGroup\PermissionGroupPolicy;
use App\Core\Permission\PermissionPolicy;
use App\Core\Role\RolePolicy;
use App\Core\User\UserPolicy;
use App\Energy\Catalog\CatalogPolicy;
use App\Energy\Comparator\ComparatorPolicy;
use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\Inspection\InspectionPolicy;
use App\Energy\MarketPrice\MarketPricePolicy;
use App\Energy\Offer\OfferPolicy;
use App\Mes\Task\TaskPolicy;
use App\Shared\Helpers\Translate;
use App\Shared\Services\PolicyAccessResolver;

use function is_string;

final readonly class NavigationProvider
{
    public function __construct(
        private PolicyAccessResolver $policyAccess,
    ) {}

    public function getVisibleTree(): array
    {
        return NavigationTreeVisibility::filter(self::tree(), fn(array $item): bool => $this->hasAccess($item));
    }

    private function hasAccess(array $item): bool
    {
        $policyClass = $item['policyClass'] ?? null;

        return $this->policyAccess->canAccess(is_string($policyClass) ? $policyClass : null);
    }

    private static function tree(): array
    {
        return [
            [
                'name' => Translate::t('Home'),
                'header' => true,
                '_children' => [
                    [
                        'name' => Translate::t('Homepage'),
                        'icon' => 'fa-solid fa-rocket',
                        'url' => '/',
                        '_children' => [],
                    ],
                ],
            ],
            [
                'name' => Translate::t('Energy'),
                'header' => true,
                '_children' => [
                    [
                        'name' => Translate::t('Cataloghi'),
                        'icon' => 'fa-solid fa-book-open',
                        'url' => '/energy/catalog',
                        'policyClass' => CatalogPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Offerte'),
                        'icon' => 'fa-solid fa-bolt',
                        'url' => '/energy/offer',
                        'policyClass' => OfferPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Comparatore'),
                        'icon' => 'fa-solid fa-ranking-star',
                        'url' => '/energy/comparator',
                        'policyClass' => ComparatorPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Confronto offerte'),
                        'icon' => 'fa-solid fa-code-compare',
                        'url' => '/energy/inspection',
                        'policyClass' => InspectionPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Storico PUN'),
                        'icon' => 'fa-solid fa-chart-line',
                        'url' => '/energy/market-price',
                        'policyClass' => MarketPricePolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Log importazioni'),
                        'icon' => 'fa-solid fa-clock-rotate-left',
                        'url' => '/energy/import-log',
                        'policyClass' => ImportLogPolicy::class,
                        '_children' => [],
                    ],
                ],
            ],
            [
                'name' => Translate::t('Gestione dati'),
                'header' => true,
                '_children' => [
                    [
                        'name' => Translate::t('Task'),
                        'icon' => 'fa-solid fa-check',
                        'url' => '/task',
                        'policyClass' => TaskPolicy::class,
                        '_children' => [],
                    ],
                ],
            ],
            [
                'name' => Translate::t('Sistema'),
                'header' => true,
                '_children' => [
                    [
                        'name' => Translate::t('Utenti'),
                        'icon' => 'fa-solid fa-users',
                        'url' => '/user',
                        'policyClass' => UserPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Ruoli'),
                        'icon' => 'fa-solid fa-shield-halved',
                        'url' => '/role',
                        'policyClass' => RolePolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Permessi'),
                        'icon' => 'fa-solid fa-key',
                        'toggle' => true,
                        '_children' => [
                            [
                                'name' => Translate::t('Permessi'),
                                'icon' => 'fa-regular fa-file-lines',
                                'url' => '/permission',
                                'policyClass' => PermissionPolicy::class,
                                '_children' => [],
                            ],
                            [
                                'name' => Translate::t('Gruppi'),
                                'icon' => 'fa-solid fa-layer-group',
                                'url' => '/permission-group',
                                'policyClass' => PermissionGroupPolicy::class,
                                '_children' => [],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
