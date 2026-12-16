<?php

namespace App\Tests\Controller;

use App\Entity\Member;
use App\Security\Role;
use App\Tests\InvisibleSpaces;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class RegistrationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use MemberTrait;

    private const PASSWORD = 'une phrase de passe 2026';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        static::mockTime('2026-12-16');
        $this->client = static::createClient();
    }

    public function testRegistrationCreatesAMemberAndLogsIn(): void
    {
        $this->register(['name' => ' Léa Martin ', 'email' => ' Lea@Example.com ']);

        $this->assertResponseRedirects('/profil', 303);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Léa Martin');
        $this->assertSelectorTextContains('main', 'lea@example.com');

        $members = $this->members();
        $this->assertCount(1, $members);
        $this->assertSame('Léa Martin', $members[0]->getName());
        $this->assertSame('lea@example.com', $members[0]->getEmail());
        $this->assertSame(Role::Member, $members[0]->getRole());
        $this->assertTrue($members[0]->isEnabled());
        $this->assertSame('2026-12-16T00:00:00+00:00', $members[0]->getRegisteredAt()->format(\DATE_ATOM));
        $this->assertNotSame(self::PASSWORD, $members[0]->getPassword());
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($members[0], self::PASSWORD));
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('invalidValues')]
    public function testInvalidRegistrationIsRefused(array $values, string $message): void
    {
        $crawler = $this->register($values);

        $this->assertResponseStatusCodeSame(422);
        // Un seul message, pour tout le formulaire.
        $this->assertSame(['Erreur : '.$message], $this->errors($crawler));
        $this->assertCount(0, $this->members());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'nom vide' => [['name' => ''], 'Indiquez votre nom.'];
        yield 'nom fait d\'espaces' => [['name' => " \u{00A0} "], 'Indiquez votre nom.'];
        yield 'nom trop court' => [['name' => 'L'], 'Le nom doit contenir entre 2 et 50 caractères.'];
        yield 'nom trop long' => [['name' => str_repeat('é', 51)], 'Le nom doit contenir entre 2 et 50 caractères.'];
        yield 'nom avec octet nul' => [['name' => "Lé\0a"], 'Ce champ contient des caractères non autorisés.'];
        yield 'nom illisible' => [['name' => "L\xE9a"], 'Ce champ contient des caractères non autorisés.'];
        yield 'email vide' => [['email' => ''], 'Indiquez votre adresse email.'];
        yield 'email fait d\'espaces' => [['email' => " \u{00A0} "], 'Indiquez votre adresse email.'];
        yield 'email mal formé' => [['email' => 'pas-un-email'], 'Cette adresse email n\'est pas valide.'];
        yield 'email trop long' => [['email' => str_repeat('a', 170).'@example.com'], 'Cette adresse email n\'est pas valide.'];
        yield 'email trop long et mal formé' => [['email' => str_repeat('a', 190)], 'Cette adresse email n\'est pas valide.'];
        yield 'email illisible' => [['email' => "a\xE9@example.com"], 'Cette adresse email n\'est pas valide.'];
        yield 'email avec octet nul' => [['email' => "a\0b@example.com"], 'Cette adresse email n\'est pas valide.'];
        yield 'mot de passe vide' => [['password][first' => '', 'password][second' => ''], 'Choisissez un mot de passe.'];
        yield 'mot de passe trop court' => [self::passwords('Court-2026!'), 'Le mot de passe doit contenir au moins 12 caractères.'];
        // 11 caractères accentués font plus de 12 octets : ce sont bien les caractères qui comptent.
        yield 'mot de passe accentué trop court' => [self::passwords('éàùçôîêâûëï'), 'Le mot de passe doit contenir au moins 12 caractères.'];
        yield 'mot de passe trop simple' => [self::passwords('aaaaaaaaaaaaaa'), 'Ce mot de passe est trop facile à deviner.'];
        // 2 100 caractères mais 4 200 octets : le hachage, qui compte en octets, lèverait une exception.
        yield 'mot de passe de plus de 4096 octets' => [self::passwords(str_repeat('éàùçôî', 350)), 'Le mot de passe est trop long.'];
        yield 'mot de passe illisible' => [self::passwords("une phrase de pass\xE9 2026"), 'Ce champ contient des caractères non autorisés.'];
        yield 'mots de passe différents' => [['password][second' => self::PASSWORD.' '], 'Les deux mots de passe ne sont pas identiques.'];
        yield 'jeton CSRF' => [['_token' => 'faux'], 'Le formulaire a expiré, réessayez.'];
    }

    #[DataProviderExternal(InvisibleSpaces::class, 'all')]
    public function testInvisibleSpaceAroundTheEmailIsRefused(string $space): void
    {
        foreach ([$space.'lea@example.com', 'lea@example.com'.$space] as $email) {
            $crawler = $this->register(['email' => $email]);

            $this->assertResponseStatusCodeSame(422);
            $this->assertSame(['Erreur : Cette adresse email n\'est pas valide.'], $this->errors($crawler));
        }
        $this->assertCount(0, $this->members());
    }

    public function testJoinedEmojiIsAcceptedInTheName(): void
    {
        $this->register(['name' => 'Léa 👩‍💻']);

        $this->assertResponseRedirects('/profil', 303);
        $this->assertSame('Léa 👩‍💻', $this->members()[0]->getName());
    }

    public function testEmailAlreadyTakenWhateverTheCase(): void
    {
        $this->createMember('lea@example.com');

        $crawler = $this->register(['email' => ' LEA@Example.com ']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Un compte existe déjà avec cette adresse.'], $this->errors($crawler));
        $this->assertCount(1, $this->members());
    }

    public function testTwoSimultaneousRegistrationsGiveTheSameMessage(): void
    {
        $form = $this->form([]);
        // Le même noyau sert l'envoi : l'écouteur ajouté ici y sera donc encore.
        $this->client->disableReboot();
        $rival = new class {
            public bool $inserted = false;

            public function onFlush(OnFlushEventArgs $event): void
            {
                if ($this->inserted) {
                    return;
                }
                $this->inserted = true;
                // La validation est passée : une autre personne prend l'adresse juste avant l'enregistrement.
                $event->getObjectManager()->getConnection()->insert('member', [
                    'email' => 'lea@example.com', 'name' => 'Rivale', 'password' => 'x', 'role' => 'ROLE_USER', 'enabled' => 'true', 'registered_at' => '2026-12-16 00:00:00',
                ]);
            }
        };
        static::getContainer()->get(EntityManagerInterface::class)->getEventManager()->addEventListener(Events::onFlush, $rival);

        $crawler = $this->client->submit($form);

        $this->assertTrue($rival->inserted);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Un compte existe déjà avec cette adresse.'], $this->errors($crawler));
        $this->assertSame('true', $crawler->filter('input[name="registration[email]"]')->attr('aria-invalid'));
        // Personne n'est connecté au compte de l'autre.
        $this->client->request('GET', '/profil');
        $this->assertResponseRedirects('/connexion');
        $members = $this->members();
        $this->assertCount(1, $members);
        $this->assertSame('Rivale', $members[0]->getName());
    }

    public function testRoleCannotBeChosenAtRegistration(): void
    {
        $form = $this->form([]);
        $values = $form->getPhpValues();
        $values['registration']['role'] = 'ROLE_ADMIN';

        $crawler = $this->client->request('POST', '/inscription', $values);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Le formulaire est invalide.'], $this->errors($crawler));
        $this->assertCount(0, $this->members());
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('arrays')]
    public function testArrayInsteadOfTextIsRefused(array $values): void
    {
        $sent = $this->form([])->getPhpValues();
        $sent['registration'] = array_merge($sent['registration'], $values);

        $crawler = $this->client->request('POST', '/inscription', $sent);

        $this->assertResponseStatusCodeSame(422);
        $this->assertCount(1, $this->errors($crawler));
        $this->assertCount(0, $this->members());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function arrays(): iterable
    {
        yield 'nom' => [['name' => ['Léa']]];
        yield 'email' => [['email' => ['lea@example.com']]];
        yield 'mot de passe' => [['password' => self::PASSWORD]];
        yield 'première saisie' => [['password' => ['first' => [self::PASSWORD], 'second' => self::PASSWORD]]];
    }

    public function testPasswordIsNeverShownAgain(): void
    {
        $crawler = $this->register(['name' => '']);

        $this->assertResponseStatusCodeSame(422);
        $fields = $crawler->filter('input[type="password"]');
        $this->assertCount(2, $fields);
        foreach ($fields as $field) {
            $this->assertSame('', $field->getAttribute('value'));
            $this->assertSame('new-password', $field->getAttribute('autocomplete'));
        }
        $this->assertStringNotContainsString(self::PASSWORD, (string) $this->client->getResponse()->getContent());
        // Le reste de la saisie n'est pas perdu.
        $this->assertInputValueSame('registration[email]', 'lea@example.com');
    }

    public function testLoggedInMemberIsSentToTheirProfile(): void
    {
        $this->register([]);

        $this->client->request('GET', '/inscription');

        $this->assertResponseRedirects('/profil');
    }

    /**
     * @return array<string, string>
     */
    private static function passwords(string $password): array
    {
        return ['password][first' => $password, 'password][second' => $password];
    }

    /**
     * @param array<string, string> $values
     */
    private function register(array $values): Crawler
    {
        return $this->client->submit($this->form($values));
    }

    /**
     * @param array<string, string> $values
     */
    private function form(array $values): Form
    {
        $fields = [];
        foreach ($values + self::passwords(self::PASSWORD) + ['name' => 'Léa Martin', 'email' => 'lea@example.com'] as $name => $value) {
            $fields['registration['.$name.']'] = $value;
        }

        return $this->client->request('GET', '/inscription')->selectButton('Créer mon compte')->form($fields);
    }

    /**
     * @return list<string>
     */
    private function errors(Crawler $crawler): array
    {
        return $crawler->filter('.form-errors li')->each(static fn (Crawler $error): string => $error->text());
    }

    /**
     * @return list<Member>
     */
    private function members(): array
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(Member::class)->findAll();
    }
}
