<?php

declare(strict_types=1);

use App\Shared\Assets\ArchitectUi\ArchitectUiAsset;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use Yiisoft\Assets\AssetManager;
use Yiisoft\Html\Html;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var string $content
 * @var AssetManager $assetManager
 */

$assetManager->register(ArchitectUiAsset::class);
$this->addCssFiles($assetManager->getCssFiles());
$this->addCssStrings($assetManager->getCssStrings());
?>
<?php $this->beginPage() ?>
<!doctype html>
<html lang="<?= Html::encode(Translate::locale()) ?>" data-time-zone="<?= Html::encode(AppTime::DISPLAY_ZONE) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::encode($this->getTitle()) ?></title>
    <link rel="icon" href="/favicon.ico">
    <?php $this->head() ?>
    <script defer src="<?= Html::encode($assetManager->getUrl(ArchitectUiAsset::class, 'scripts/app.js')) ?>"></script>
</head>
<body class="app-public">
<?php $this->beginBody() ?>
<header class="app-public-header">
    <div class="container d-flex align-items-center justify-content-between">
        <div class="app-public-brand">
            <i class="fa-solid fa-bolt" aria-hidden="true"></i>
            <span>Comparatore<span class="text-primary">Luce</span></span>
        </div>
        <nav class="d-flex align-items-center gap-2 gap-sm-3">
            <a class="btn app-public-login" href="/login">
                <i class="fa-regular fa-circle-user me-1" aria-hidden="true"></i>
                <?= Translate::t('Accedi') ?>
            </a>
            <a class="btn btn-primary btn-shadow" href="/register"><?= Translate::t('Registrati') ?></a>
        </nav>
    </div>
</header>
<main>
    <?= $content ?>
</main>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
