<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Models;

final class PluginSettings extends \System\Models\SettingModel
{
    public $settingsCode = 'kladero_veratag_settings';
    public $settingsFields = 'fields.yaml';
}
