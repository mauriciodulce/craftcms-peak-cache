<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\ServerRules\ServerRules;

class RulesCommand extends Command
{
    protected $signature = 'peak-cache:rules {server : nginx, apache or caddy}';

    protected $description = 'Print the rules that let the web server answer without PHP';

    public function handle(ServerRules $rules): int
    {
        $server = $this->argument('server');
        $server = is_string($server) ? strtolower($server) : '';
        $text = $rules->all()[$server === 'litespeed' ? 'apache' : $server] ?? null;

        if ($text === null) {
            $this->components->error('Choose nginx, apache or caddy. LiteSpeed uses the rules of Apache.');

            return self::FAILURE;
        }

        $this->output->writeln($text, $this->output::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
