<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Telegram\Bot\Objects\Update;
use TelegramBotEssentials\Settings\DTOs\Setting;
use TelegramBotEssentials\Settings\Enums\SettingType;
use TelegramBotEssentials\Settings\Telegram\CallbackQueries\Admin\BotSettingsQuery;
use TelegramBotEssentials\Settings\Telegram\Features\Admin\BotSettingsFeature;

uses(RefreshDatabase::class);

const LONG_DIRECTORY = 'announcements.alerts.vshop.free_test_unclaimed';
const LONG_KEY = LONG_DIRECTORY.'.after_hours_enabled';

beforeEach(function () {
    foreach (['announcements', 'announcements.alerts', 'announcements.alerts.vshop', LONG_DIRECTORY] as $key) {
        settings()->addSetting(new Setting(key: $key, label: $key, type: SettingType::DIRECTORY));
    }
    settings()->addSetting(new Setting(key: LONG_KEY, label: 'Enabled', type: SettingType::CHECKBOX, default: false));

    $bot = $this->makeBot();
    wHook()->setBot($bot);
    wHook()->setApi(telegramApi((string) $bot->bot_token));
    wHook()->setUpdate(new Update([
        'update_id' => 1,
        'callback_query' => ['id' => '1', 'from' => ['id' => 1, 'is_bot' => false, 'first_name' => 'T'], 'data' => 'x',
            'message' => ['message_id' => 1, 'date' => 1, 'chat' => ['id' => 1, 'type' => 'private']]],
    ]));
});

/** @return list<string> */
function menuCallbacks(string $depth): array
{
    $markup = json_decode((string) json_encode(BotSettingsFeature::menu($depth)->replyMarkup), true);

    return collect($markup['inline_keyboard'])->flatten(1)->pluck('callback_data')->all();
}

it('keeps the buttons of long setting keys within Telegram\'s limit', function () {
    $callbacks = [...menuCallbacks('announcements.alerts.vshop'), ...menuCallbacks(LONG_DIRECTORY)];

    expect($callbacks)->not->toBeEmpty()
        ->and(max(array_map('strlen', $callbacks)))->toBeLessThanOrEqual(64);
});

it('changes the setting a shortened button stands for', function () {
    app(BotSettingsQuery::class)->update(BotSettingsFeature::ref(LONG_KEY));

    expect((bool) settings()->get(LONG_KEY))->toBeTrue();
});

it('leaves short keys readable in the button', function () {
    expect(BotSettingsFeature::ref('locale'))->toBe('locale')
        ->and(BotSettingsFeature::key('locale'))->toBe('locale');
});
