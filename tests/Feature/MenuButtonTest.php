<?php

declare(strict_types=1);

use TelegramBotEssentials\Settings\DTOs\MenuButton;
use TelegramBotEssentials\Settings\DTOs\Setting;
use TelegramBotEssentials\Settings\Enums\SettingType;
use TelegramBotEssentials\Settings\Telegram\Features\Admin\BotSettingsFeature;

it('shows a menu button only inside its directory', function () {
    wHook()->setBot($this->makeBot());
    settings()->addSetting(new Setting(key: 'tools', label: 'Tools', type: SettingType::DIRECTORY));
    settings()->addMenuButton(new MenuButton('tools', fn () => 'Run it', fn () => 'RUN'));

    $buttons = fn (?string $depth) => json_encode(BotSettingsFeature::menu($depth)->replyMarkup);

    expect($buttons('tools'))->toContain('Run it')
        ->and($buttons(null))->not->toContain('Run it');
});
