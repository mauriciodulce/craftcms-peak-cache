<?php

namespace MauricioDulce\PeakCache\ServerRules;

readonly class ServerRules
{
    public function __construct(private RuleValues $values) {}

    /** @return array{nginx: string, apache: string, caddy: string} */
    public function all(): array
    {
        return [
            'nginx' => NginxRules::render($this->values),
            'apache' => ApacheRules::render($this->values),
            'caddy' => CaddyRules::render($this->values),
        ];
    }
}
