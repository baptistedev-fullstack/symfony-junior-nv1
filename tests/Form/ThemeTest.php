<?php

namespace App\Tests\Form;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

class ThemeTest extends WebTestCase
{
    public function testErrorsAreLinkedToTheirField(): void
    {
        $crawler = $this->submitRegistration(['registration[name]' => '']);

        $input = $crawler->filter('input[name="registration[name]"]');
        $this->assertSame('true', $input->attr('aria-invalid'));
        $error = $crawler->filter('#'.$input->attr('aria-describedby'));
        $this->assertStringContainsString('Indiquez votre nom.', $error->text());
        // L'erreur est dite par un texte, pas seulement par la couleur.
        $this->assertStringContainsString('Erreur :', $error->text());
    }

    public function testHelpAndErrorAreBothAnnounced(): void
    {
        $crawler = $this->submitRegistration(['registration[password][first]' => 'court', 'registration[password][second]' => 'court']);

        $ids = explode(' ', (string) $crawler->filter('input[name="registration[password][first]"]')->attr('aria-describedby'));
        $this->assertCount(2, $ids);
        $texts = implode('|', array_map(static fn (string $id): string => $crawler->filter('#'.$id)->text(), $ids));
        $this->assertStringContainsString('Au moins 12 caractères', $texts);
        $this->assertStringContainsString('Le mot de passe doit contenir au moins 12 caractères.', $texts);
    }

    public function testValidFieldIsNotMarkedInvalid(): void
    {
        $crawler = $this->submitRegistration(['registration[name]' => '']);

        $this->assertNull($crawler->filter('input[name="registration[email]"]')->attr('aria-invalid'));
        $this->assertNull($crawler->filter('input[name="registration[email]"]')->attr('aria-describedby'));
    }

    public function testFormPagesLoadTheSingleSubmitScript(): void
    {
        $client = static::createClient();

        foreach (['/inscription', '/connexion'] as $url) {
            $script = $client->request('GET', $url)->filter('script[src="/js/single-submit.js"]');
            $this->assertCount(1, $script, $url);
            $this->assertNotNull($script->attr('defer'), $url);
        }
        $this->assertFileExists(static::getContainer()->getParameter('kernel.project_dir').'/public/js/single-submit.js');
    }

    /**
     * @param array<string, string> $values
     */
    private function submitRegistration(array $values): Crawler
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');

        return $client->submitForm('Créer mon compte', $values + [
            'registration[name]' => 'Léa Martin',
            'registration[email]' => 'lea@example.com',
            'registration[password][first]' => 'une phrase de passe 2026',
            'registration[password][second]' => 'une phrase de passe 2026',
        ]);
    }
}
