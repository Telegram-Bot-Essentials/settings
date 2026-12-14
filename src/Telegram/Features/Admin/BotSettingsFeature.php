<?php

namespace TelegramBotEssentials\Settings\Telegram\Features\Admin;

use Telegram\Bot\Keyboard\Button;
use Telegram\Bot\Keyboard\Keyboard;
use TelegramBotEssentials\Essence\Telegram\TelegramResponse;
use TelegramBotEssentials\Settings\DTOs\Setting;
use TelegramBotEssentials\Settings\Enums\SettingType;

class BotSettingsFeature
{
    public static string $type = 'BTSTNG';

    /** Longest key a button can carry and still leave room for the method and an option. */
    private const MAX_KEY_IN_BUTTON = 36;

    /**
     * What a button carries for a setting key: the key itself, or a short
     * digest when it would push the data past Telegram's 64-byte limit.
     */
    public static function ref(string $key): string
    {
        return strlen($key) <= self::MAX_KEY_IN_BUTTON ? $key : '~'.substr(hash('sha256', $key), 0, 16);
    }

    /** The setting key a button carried; a digest of a setting that is gone stays as it is. */
    public static function key(string $ref): string
    {
        if (! str_starts_with($ref, '~')) {
            return $ref;
        }

        foreach (settings()->getSettings() as $setting) {
            if ($setting instanceof Setting && self::ref($setting->key) === $ref) {
                return $setting->key;
            }
        }

        return $ref;
    }

    public static function menu(?string $depth = null): TelegramResponse
    {
        if ($depth === '') {
            $depth = null;
        }

        if (settings()->getSettings()->isEmpty()) {
            return new TelegramResponse(
                text: __('tbe-settings::bot_settings.menu.empty'),
            );
        }

        $directorySetting = $depth ? settings()->getSetting($depth) : null;

        $text = $directorySetting
            ? '<b>'.$directorySetting->getLabel().'</b>'
            : __('tbe-settings::bot_settings.menu.title');

        if ($directorySetting && $directorySetting->getDescription() !== null) {
            $text .= "\r\n".'<i>'.$directorySetting->getDescription().'</i>';
        }

        $replyMarkup = Keyboard::make()
            ->inline();

        $notSet = __('tbe::general.status.notSet');
        $NA = "<u>{$notSet}</u>";

        $text .= "\r\n";
        $text .= "\r\n";

        $depthSegments = $depth ? explode('.', $depth) : [];

        $settingsOfDepth = settings()->getSettings()->filter(function ($setting) use ($depthSegments) {
            $keySegments = explode('.', $setting->key);

            if (empty($depthSegments)) {
                return count($keySegments) === 1;
            }

            if (count($keySegments) <= count($depthSegments)) {
                return false;
            }

            if (array_slice($keySegments, 0, count($depthSegments)) !== $depthSegments) {
                return false;
            }

            return count($keySegments) === count($depthSegments) + 1;
        });

        $keys = [];

        $settingsOfDepth->each(function ($setting) use (&$keys, &$text, $NA) {
            $value = null;
            $key = self::renderSettingKey($setting);
            if ($key) {
                $keys[] = $key;
            }
            if ($setting->type === SettingType::DIRECTORY) {
                if ($setting->getDescription() !== null) {
                    $text .= '<b>'.$setting->getLabel().'</b>'."\r\n";
                    $text .= '  <i>'.$setting->getDescription().'</i>'."\r\n";
                }

                return;
            }
            switch ($setting->type) {
                case SettingType::CHECKBOX:
                    $value = settings()->get($setting->key)
                        ? __('tbe::general.status.enabled')
                        : __('tbe::general.status.disabled');
                    break;
                case SettingType::SENSITIVE:
                    $value = settings()->get($setting->key) ? '<tg-spoiler>'.(settings()->get($setting->key)).'</tg-spoiler>' : $NA;
                    break;
                case SettingType::MULTISELECT:
                    $value = settings()->get($setting->key) ? implode(', ', settings()->get($setting->key) ?? []) : $NA;
                    break;
                case SettingType::SELECT:
                    $currentValue = settings()->get($setting->key);
                    $value = $currentValue
                        ? $setting->getOptionLabel($currentValue)
                        : $NA;
                    break;
                default:
                    $value = settings()->get($setting->key) ?? $NA;
                    break;
            }
            if (isset($value)) {
                $text .= '<b>'.$setting->getLabel().'</b>: <i>'.$value.'</i>';
                $text .= "\r\n";
            }
        });

        $keys = array_values(array_filter($keys));
        if (! empty($keys)) {
            addInlineKeysSmartSorted($replyMarkup, $keys, 3);
        }

        foreach ($depth ? settings()->getMenuButtons($depth) : [] as $button) {
            $replyMarkup->row([
                Keyboard::inlineButton([
                    'text' => ($button->label)(),
                    'callback_data' => ($button->callbackData)(),
                ]),
            ]);
        }

        if ($depth) {
            $replyMarkup->row([
                Keyboard::inlineButton([
                    'text' => __('tbe::general.keys.back'),
                    'callback_data' => encodeCallback(self::$type, 'menu', [self::ref(self::cropLastDepth($depth))]),
                ]),
            ]);
        }

        return new TelegramResponse(
            text: $text,
            replyMarkup: $replyMarkup,
            parseMode: 'HTML'
        );
    }

    public static function renderSettingKey(Setting $setting): ?Button
    {
        switch ($setting->type) {
            case SettingType::DIRECTORY:
                return Keyboard::inlineButton([
                    'text' => $setting->getLabel().' '.$setting->getTypeEmoji(),
                    'callback_data' => encodeCallback(self::$type, 'menu', [self::ref($setting->key)]),
                ]);
            case SettingType::ENUM:
                return Keyboard::inlineButton([
                    'text' => $setting->getTypeEmoji().' '.$setting->getLabel().': '.(settings()->get($setting->key) ?? __('tbe::general.status.notSet')),
                    'callback_data' => encodeCallback(self::$type, 'update', [self::ref($setting->key)]),
                ]);
            default:
                return Keyboard::inlineButton([
                    'text' => $setting->getLabel().' '.$setting->getTypeEmoji(),
                    'callback_data' => encodeCallback(self::$type, 'update', [self::ref($setting->key)]),
                ]);
        }
    }

    public static function select(Setting $setting): TelegramResponse
    {
        $body = __('tbe-settings::bot_settings.selectors.no_options');

        $replyMarkup = Keyboard::make()
            ->inline();

        $currentValue = settings()->get($setting->key);
        $options = $setting->getOptions();

        $keys = [];
        foreach ($options as $optionKey => $label) {
            $keys[] = Keyboard::inlineButton([
                'text' => $label.' '.($currentValue == $optionKey ? '✅' : ''),
                'callback_data' => encodeCallback(self::$type, 'select', [self::ref($setting->key), $optionKey]),
            ]);
        }
        if (count($keys) > 0) {
            $body = __('tbe-settings::bot_settings.selectors.prompt');
        }
        addInlineKeysSmartSorted($replyMarkup, $keys, 2);

        $replyMarkup->row([
            Keyboard::inlineButton([
                'text' => __('tbe::general.keys.back'),
                'callback_data' => encodeCallback(self::$type, 'menu'),
            ]),
        ]);

        return new TelegramResponse(
            text: self::promptHeader($setting)."\r\n\r\n".$body,
            replyMarkup: $replyMarkup,
            parseMode: 'HTML',
        );
    }

    public static function multiselect(Setting $setting)
    {
        $body = __('tbe-settings::bot_settings.selectors.no_options');

        $replyMarkup = Keyboard::make()
            ->inline();

        $currentValue = settings()->get($setting->key);
        $options = $setting->getOptions();

        $keys = [];
        foreach ($options as $optionKey => $value) {
            $exist = in_array((string) $optionKey, array_map('strval', $currentValue), true);
            $keys[] = Keyboard::inlineButton([
                'text' => $value.' '.($exist ? '✅' : ''),
                'callback_data' => encodeCallback(self::$type, 'multiSelect', [self::ref($setting->key), $optionKey, $exist]),
            ]);
        }
        if (count($keys) > 0) {
            $body = __('tbe-settings::bot_settings.selectors.prompt');
        }
        addInlineKeysSmartSorted($replyMarkup, $keys, 2);

        $replyMarkup->row([
            Keyboard::inlineButton([
                'text' => __('tbe::general.keys.back'),
                'callback_data' => encodeCallback(self::$type, 'menu'),
            ]),
        ]);

        return new TelegramResponse(
            text: self::promptHeader($setting)."\r\n\r\n".$body,
            replyMarkup: $replyMarkup,
            parseMode: 'HTML',
        );
    }

    private static function promptHeader(Setting $setting): string
    {
        $header = '<b>'.$setting->getLabel().'</b>';

        if ($setting->getDescription() !== null) {
            $header .= "\r\n".'<i>'.$setting->getDescription().'</i>';
        }

        return $header;
    }

    private static function cropLastDepth(string $depth): string
    {
        $data = explode('.', $depth);
        array_pop($data);

        return implode('.', $data);
    }
}
