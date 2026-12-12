<?php

declare(strict_types=1);

// The unit tests cover the classes that work without a database: settings,
// form models and helpers. Yii and Craft's static class are loaded the way
// Craft's own bootstrap does it, with a bare Yii application for translations.

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/vendor/craftcms/cms/src/Craft.php';

new yii\console\Application([
    'id' => 'pdfgate-tests',
    'basePath' => dirname(__DIR__),
    'language' => 'en-US',
    'sourceLanguage' => 'en-US',
    'components' => [
        'i18n' => [
            'translations' => [
                '*' => [
                    'class' => yii\i18n\PhpMessageSource::class,
                    'sourceLanguage' => 'en-US',
                    'forceTranslation' => true,
                    'basePath' => dirname(__DIR__) . '/src/translations',
                ],
            ],
        ],
    ],
]);
