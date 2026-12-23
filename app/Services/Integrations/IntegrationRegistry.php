<?php

namespace App\Services\Integrations;

use App\Services\Integrations\Contracts\IntegrationDriverInterface;
use App\Services\Integrations\Drivers\EmailDriver;
use App\Services\Integrations\Drivers\FacebookDriver;
use App\Services\Integrations\Drivers\GeminiDriver;
use App\Services\Integrations\Drivers\InstagramDriver;
use App\Services\Integrations\Drivers\KnowledgeAIDriver;
use App\Services\Integrations\Drivers\OpenAIDriver;
use App\Services\Integrations\Drivers\OpenRouterDriver;
use App\Services\Integrations\Drivers\PostgreSQLDriver;
use App\Services\Integrations\Drivers\TelegramDriver;
use App\Services\Integrations\Drivers\WhatsAppDriver;
use InvalidArgumentException;

class IntegrationRegistry
{
    /** @var array<string, IntegrationDriverInterface> */
    private array $drivers = [];

    public function __construct()
    {
        $list = [
            new WhatsAppDriver,
            new TelegramDriver,
            new FacebookDriver,
            new InstagramDriver,
            new EmailDriver,
            new OpenAIDriver,
            new GeminiDriver,
            new OpenRouterDriver,
            new KnowledgeAIDriver,
            new PostgreSQLDriver,
        ];

        foreach ($list as $driver) {
            $this->drivers[$driver->provider()] = $driver;
        }
    }

    /**
     * @return array<string, IntegrationDriverInterface>
     */
    public function all(): array
    {
        return $this->drivers;
    }

    public function get(string $provider): IntegrationDriverInterface
    {
        if (! isset($this->drivers[$provider])) {
            throw new InvalidArgumentException("Unsupported integration provider: {$provider}");
        }

        return $this->drivers[$provider];
    }
}
