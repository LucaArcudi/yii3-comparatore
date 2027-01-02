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
use App\Energy\Municipality\MunicipalityPolicy;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Tariff\TariffPolicy;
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
                'name' => Translate::t('Analisi'),
                'header' => true,
                '_children' => [
                    [
                        'name' => Translate::t('Comparatore'),
                        'icon' => 'fa-solid fa-ranking-star',
                        'url' => '/energy/comparator',
                        'policyClass' => ComparatorPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Variazioni offerte'),
                        'icon' => 'fa-solid fa-code-compare',
                        'url' => '/energy/inspection',
                        'policyClass' => InspectionPolicy::class,
                        '_children' => [],
                    ],
                ],
            ],
            [
                'name' => Translate::t('Dati'),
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
                        'name' => Translate::t('Storico PUN'),
                        'icon' => 'fa-solid fa-chart-line',
                        'url' => '/energy/market-price',
                        'policyClass' => MarketPricePolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Tariffe elettriche'),
                        'icon' => 'fa-solid fa-file-invoice-dollar',
                        'url' => '/energy/tariff',
                        'policyClass' => TariffPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Comuni ISTAT'),
                        'icon' => 'fa-solid fa-map-location-dot',
                        'url' => '/energy/municipality',
                        'policyClass' => MunicipalityPolicy::class,
                        '_children' => [],
                    ],
                ],
            ],
            [
                'name' => Translate::t('Importazioni'),
                'header' => true,
                '_children' => [
                    [
                        'name' => Translate::t('Offerte'),
                        'icon' => 'fa-solid fa-file-import',
                        'url' => '/energy/import-log/catalog',
                        'policyClass' => ImportLogPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Storico PUN'),
                        'icon' => 'fa-solid fa-chart-line',
                        'url' => '/energy/import-log/pun',
                        'policyClass' => ImportLogPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Tariffe elettriche'),
                        'icon' => 'fa-solid fa-file-invoice-dollar',
                        'url' => '/energy/import-log/tariff',
                        'policyClass' => ImportLogPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Comuni ISTAT'),
                        'icon' => 'fa-solid fa-map-location-dot',
                        'url' => '/energy/import-log/istat',
                        'policyClass' => ImportLogPolicy::class,
                        '_children' => [],
                    ],
                    [
                        'name' => Translate::t('Località ISTAT'),
                        'icon' => 'fa-solid fa-location-dot',
                        'url' => '/energy/import-log/locality',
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
