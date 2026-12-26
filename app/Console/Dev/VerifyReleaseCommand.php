<?php

declare(strict_types=1);

namespace App\Console\Dev;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Confere se o repositório pode ser mostrado. O usuário, o nome do dono e a pasta pessoal vêm do sistema na hora: nada
 * disso fica escrito aqui.
 */
final class VerifyReleaseCommand extends Command
{
    private const array COMMUNITY = [
        'README.md', 'README.en.md', 'LICENSE', 'CONTRIBUTING.md', 'CODE_OF_CONDUCT.md', 'SECURITY.md',
        '.github/ISSUE_TEMPLATE/config.yml', '.github/ISSUE_TEMPLATE/erro.md', '.github/ISSUE_TEMPLATE/ideia.md',
        '.github/PULL_REQUEST_TEMPLATE.md', 'docs/first-issues.md', 'docs/owner-steps.md',
    ];

    protected $signature = 'seatline:verify-release';

    protected $description = 'Confere arquivos de comunidade, workflows, dados pessoais, ferramentas soltas e a página do projeto';

    public function handle(): int
    {
        $files = $this->lines('git', 'ls-files', '--cached', '--others', '--exclude-standard');
        $checks = [
            'arquivos de comunidade e licença MIT' => $this->community(),
            'workflows' => $this->workflows(),
            'dado pessoal nos arquivos' => $this->personalInFiles($files),
            'dado pessoal no histórico' => $this->personalInHistory(),
            'ferramentas em .mjs, .py ou .sh' => array_values(preg_grep('/\.(mjs|py|sh)$/', $files) ?: []),
            'página sem pedido a outro domínio' => $this->strangers(),
            'arquivos e mídia da página' => $this->media(),
        ];

        $hasFailed = false;
        foreach ($checks as $name => $problems) {
            if (empty($problems)) {
                $this->info("passou  {$name}");

                continue;
            }
            $hasFailed = true;
            $this->error("falhou  {$name}");
            foreach ($problems as $problem) {
                $this->line("        {$problem}");
            }
        }

        return $hasFailed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function community(): array
    {
        $problems = [];
        foreach (self::COMMUNITY as $path) {
            if (! File::exists(base_path($path)) || File::size(base_path($path)) === 0) {
                $problems[] = "falta {$path}";
            }
        }
        if (File::exists(base_path('LICENSE')) && ! str_starts_with(File::get(base_path('LICENSE')), 'MIT License')) {
            $problems[] = 'LICENSE não é a MIT';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function workflows(): array
    {
        $problems = [];
        foreach (['ci', 'pages'] as $name) {
            try {
                $jobs = Yaml::parseFile(base_path(".github/workflows/{$name}.yml"))['jobs'] ?? [];
            } catch (ParseException $exception) {
                $problems[] = $exception->getMessage();

                continue;
            }
            if (empty($jobs)) {
                $problems[] = "{$name}.yml não tem jobs";
            }
            foreach ($jobs as $id => $job) {
                if (! isset($job['runs-on'], $job['steps'])) {
                    $problems[] = "{$name}.yml: {$id} sem runs-on ou steps";
                }
                foreach (array_diff((array) ($job['needs'] ?? []), array_keys($jobs)) as $missing) {
                    $problems[] = "{$name}.yml: {$id} espera por {$missing}, que não existe";
                }
            }
        }

        return $problems;
    }

    /**
     * @param  list<string>  $files
     * @return list<string>
     */
    private function personalInFiles(array $files): array
    {
        $problems = [];
        foreach ($files as $path) {
            if (is_file(base_path($path)) && $this->isPersonal($path.File::get(base_path($path)))) {
                $problems[] = $path;
            }
        }

        return $problems;
    }

    /**
     * Autor, mensagem e conteúdo de cada commit de todas as branches.
     *
     * @return list<string>
     */
    private function personalInHistory(): array
    {
        $problems = [];
        foreach ($this->lines('git', 'log', '--all', '--format=%H') as $commit) {
            if ($this->isPersonal(implode("\n", $this->lines('git', 'show', '--format=fuller', '--text', $commit)))) {
                $problems[] = $commit;
            }
        }

        return $problems;
    }

    private function isPersonal(string $text): bool
    {
        $account = posix_getpwuid(posix_geteuid());
        if ($account === false) {
            return false;
        }

        foreach ([dirname($account['dir']).'/', $account['name'], mb_trim($account['gecos'])] as $secret) {
            if (mb_strlen($secret) > 3 && stripos($text, $secret) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Link para outro site pode. Qualquer outro endereço de fora seria um pedido ao abrir a página.
     *
     * @return list<string>
     */
    private function strangers(): array
    {
        $problems = [];
        foreach (File::allFiles(base_path('site')) as $file) {
            if (! in_array($file->getExtension(), ['html', 'css', 'js', 'svg', 'json'], true)) {
                continue;
            }
            $text = (string) preg_replace(['/<a\s[^>]*>/', '/xmlns="[^"]*"/'], '', $file->getContents());
            preg_match_all('#(?:https?:|["\'(])//[^\s"\')]+#', $text, $found);
            foreach ($found[0] as $address) {
                $problems[] = $file->getRelativePathname().': '.$address;
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function media(): array
    {
        preg_match_all('/(?:src|srcset|href|poster)="([^"#:]+)"/', File::get(base_path('site/index.html')), $found);
        $kept = array_map(fn ($file): string => 'media/'.$file->getRelativePathname(), File::allFiles(base_path('site/media')));

        $problems = [];
        foreach (array_unique([...$found[1], ...$kept]) as $path) {
            if (! File::exists(base_path("site/{$path}")) || File::size(base_path("site/{$path}")) === 0) {
                $problems[] = "site/{$path} não existe ou está vazio";
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function lines(string ...$command): array
    {
        $output = new Process($command, base_path(), timeout: 120)->mustRun()->getOutput();

        return array_values(array_filter(explode("\n", $output), fn (string $line): bool => $line !== ''));
    }
}
