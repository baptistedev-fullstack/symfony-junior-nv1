<?php

namespace App\Tests\Docs;

use App\Tests\Controller\Admin\AccessMatrixTest;
use PHPUnit\Framework\TestCase;

class DocsConsistencyTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function testRequiredDocsExist(): void
    {
        foreach (['README.md', 'docs/arborescence.md', 'docs/versions.md', 'docs/base-de-donnees.md', 'docs/docker.md', 'docs/ci-cd.md', 'docs/formations/index.md'] as $file) {
            self::assertFileExists(self::ROOT.'/'.$file);
        }
    }

    public function testDatabaseDocDescribesEveryTable(): void
    {
        $markdown = $this->read('docs/base-de-donnees.md');

        self::assertMatchesRegularExpression('/^```mermaid\s*\n\s*erDiagram\b/m', $markdown, 'base-de-donnees.md doit contenir un diagramme Mermaid erDiagram.');

        $tables = [
            'member' => ['id', 'email', 'password', 'enabled', 'registered_at', 'name', 'role'],
        ];
        foreach ($tables as $table => $columns) {
            // Le bloc « table { ... } » du diagramme : une colonne citée pour une autre table ne compte pas.
            self::assertSame(1, preg_match(sprintf('/^\s*%s \{\n(.*?)^\s*\}/ms', $table), $markdown, $block), sprintf('base-de-donnees.md doit décrire la table %s.', $table));
            foreach ($columns as $column) {
                self::assertMatchesRegularExpression(sprintf('/\s%s(\s|$)/m', $column), $block[1], sprintf('La table %s doit citer la colonne %s.', $table, $column));
            }
        }
    }

    public function testRelativeLinksResolve(): void
    {
        $checked = 0;
        $broken = [];
        foreach ($this->markdownFiles() as $file) {
            foreach ($this->relativeLinks($file) as $link) {
                ++$checked;
                if (null === $this->resolve($file, $link)) {
                    $broken[] = $this->fromRoot($file).' -> '.$link;
                }
            }
        }

        self::assertGreaterThan(0, $checked, 'Aucun lien relatif trouvé.');
        self::assertSame([], $broken, 'Liens relatifs cassés.');
    }

    public function testEveryConceptFileLinksToProjectCode(): void
    {
        $files = glob(self::ROOT.'/docs/formations/0*.md') ?: [];
        self::assertCount(9, $files);

        foreach ($files as $file) {
            $targets = array_map(fn (string $link): ?string => $this->resolve($file, $link), $this->relativeLinks($file));
            $codeLinks = array_filter($targets, static fn (?string $target): bool => null !== $target
                && 'README.md' !== $target
                && !str_starts_with($target, 'docs/'));

            self::assertNotEmpty($codeLinks, $this->fromRoot($file).' ne renvoie vers aucun fichier du projet.');
        }
    }

    /**
     * Le tableau des droits de la fiche 5 et celui que la suite de tests vérifie case par case sont le même.
     */
    public function testAccessTableMatchesTheTestedOne(): void
    {
        $markdown = $this->read('docs/formations/05-roles-et-voters.md');
        $header = '| Action | '.implode(' | ', AccessMatrixTest::ACTORS)." |\n";
        self::assertSame(1, substr_count($markdown, $header), 'La fiche 5 doit contenir une fois le tableau des droits.');

        // Les lignes qui suivent l'en-tête et le trait de séparation, jusqu'à la fin du tableau.
        $table = substr($markdown, strpos($markdown, $header) + \strlen($header));
        self::assertSame(1, preg_match('/^\|(?:-+\|)+\n((?:\|.*\|\n)+)/', $table, $rows), 'Tableau des droits illisible.');

        $documented = [];
        foreach (explode("\n", trim($rows[1])) as $row) {
            $cells = array_map(trim(...), explode('|', trim($row, '|')));
            $documented[] = [array_shift($cells), $cells];
        }

        $tested = array_map(null, array_keys(AccessMatrixTest::TABLE), array_values(AccessMatrixTest::TABLE));
        self::assertSame($tested, $documented);
    }

    public function testVersionsMatchLockFile(): void
    {
        $versions = $this->read('docs/versions.md');
        $composer = json_decode($this->read('composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        $lock = json_decode($this->read('composer.lock'), true, flags: \JSON_THROW_ON_ERROR);

        $locked = array_column([...$lock['packages'], ...$lock['packages-dev']], 'version', 'name');
        $direct = array_keys([...$composer['require'], ...$composer['require-dev']]);
        $packages = array_filter($direct, static fn (string $name): bool => str_contains($name, '/'));
        self::assertNotEmpty($packages);

        foreach ($packages as $package) {
            self::assertArrayHasKey($package, $locked);
            self::assertVersionRow($package, $locked[$package], $versions);
        }

        self::assertSame(1, preg_match('/^FROM dunglas\/frankenphp:([\d.]+)-php([\d.]+)-/m', $this->read('Dockerfile'), $image));
        self::assertVersionRow('FrankenPHP', $image[1], $versions);
        self::assertVersionRow('PHP', $image[2], $versions);
        self::assertVersionRow('Symfony', $composer['extra']['symfony']['require'], $versions);

        self::assertSame(1, preg_match('/^\s*image:\s*postgres:\$\{POSTGRES_VERSION:-([\d.]+)\}-/m', $this->read('compose.yaml'), $postgres));
        self::assertVersionRow('PostgreSQL', $postgres[1], $versions);
    }

    /**
     * Cherche une ligne de tableau : le nom et la version doivent être sur la même ligne.
     */
    private static function assertVersionRow(string $name, string $version, string $markdown): void
    {
        $row = sprintf('/^\|\s*`?%s`?\s*\|\s*`?%s`?\s*\|/m', preg_quote($name, '/'), preg_quote($version, '/'));

        self::assertMatchesRegularExpression($row, $markdown, sprintf('versions.md doit indiquer %s en version %s.', $name, $version));
    }

    /**
     * @return list<string>
     */
    private function markdownFiles(): array
    {
        $files = [self::ROOT.'/README.md'];
        if (!is_dir(self::ROOT.'/docs')) {
            return $files;
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT.'/docs', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ('md' === $file->getExtension()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Renvoie les cibles des liens Markdown, sans les URL absolues ni les ancres internes.
     *
     * @return list<string>
     */
    private function relativeLinks(string $file): array
    {
        $markdown = is_file($file) ? file_get_contents($file) : '';
        $withoutFences = preg_replace('/^```.*?^```/ms', '', $markdown);
        preg_match_all('/\]\(([^)\s]*)[^)]*\)/', $withoutFences, $matches);

        $links = [];
        foreach ($matches[1] as $target) {
            if (!preg_match('#^https?://#', $target) && !str_starts_with($target, '#')) {
                $links[] = $target;
            }
        }

        return $links;
    }

    /**
     * Renvoie le chemin de la cible depuis la racine, ou null si elle n'existe pas dans le projet.
     */
    private function resolve(string $file, string $link): ?string
    {
        $target = strtok($link, '#');
        $path = false === $target ? false : realpath(dirname($file).'/'.$target);
        if (false === $path) {
            return null;
        }

        $root = realpath(self::ROOT);
        if ($path !== $root && !str_starts_with($path, $root.'/')) {
            return null;
        }

        return substr($path, strlen($root) + 1);
    }

    private function fromRoot(string $file): string
    {
        return substr(realpath($file) ?: $file, strlen(realpath(self::ROOT)) + 1);
    }

    private function read(string $file): string
    {
        return file_exists(self::ROOT.'/'.$file) ? file_get_contents(self::ROOT.'/'.$file) : '';
    }
}
