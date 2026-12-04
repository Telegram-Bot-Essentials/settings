<?php

namespace TelegramBotEssentials\Settings\DTOs;

use Closure;

/**
 * An action offered inside a settings directory, for what is not a value to
 * edit. Both parts are closures so they resolve for the bot being served.
 * The callback query it points to checks its own ability.
 */
class MenuButton
{
    public function __construct(
        public string $directory,
        public Closure $label,
        public Closure $callbackData,
    ) {}
}
