<?php

namespace App\Tests\Entity;

use App\Entity\Member;
use App\Security\Role;
use App\Tests\InvisibleSpaces;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;

class MemberTest extends TestCase
{
    public function testEmailIsNormalized(): void
    {
        $member = new Member(' Léa@Example.COM ', 'Léa', new DatePoint('2026-01-10 10:00 UTC'));
        $this->assertSame('léa@example.com', $member->getEmail());
        $this->assertSame('léa@example.com', $member->getUserIdentifier());

        $member->changeEmail("\tBOB@Example.com ");
        $this->assertSame('bob@example.com', $member->getEmail());
    }

    #[DataProviderExternal(InvisibleSpaces::class, 'all')]
    public function testInvisibleSpaceAtTheEdgesIsNeverStored(string $space): void
    {
        foreach ([$space.'lea@example.com', 'lea@example.com'.$space, ' '.$space.' lea@example.com'] as $email) {
            try {
                $member = new Member($email, 'Léa', new DatePoint('2026-01-10 10:00 UTC'));
                $this->fail('Adresse acceptée : '.json_encode($member->getEmail()));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[DataProvider('unreadableEmails')]
    public function testUnreadableEmailIsRefused(string $email): void
    {
        $date = new DatePoint('2026-01-10 10:00 UTC');
        $member = new Member('a@example.com', 'A', $date);

        try {
            $member->changeEmail($email);
            $this->fail('changeEmail() aurait dû refuser cette adresse.');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame('a@example.com', $member->getEmail());

        $this->expectException(\InvalidArgumentException::class);
        new Member($email, 'A', $date);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableEmails(): iterable
    {
        yield 'UTF-8 invalide' => ["a\xE9@example.com"];
        yield 'octet nul au milieu' => ["a\0b@example.com"];
        yield 'octet nul au bord' => ["a@example.com\0"];
        yield 'vide' => [''];
        yield 'espaces seuls' => ["  \t"];
        yield 'espace insécable seul' => ["\u{00A0}"];
    }

    public function testDifferentInvalidBytesAreNotMergedIntoOneAddress(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Member::normalizeEmail("a\xE9@example.com");
    }

    public function testRolesComeFromTheEnum(): void
    {
        $date = new DatePoint('2026-01-10 10:00 UTC');

        $this->assertSame(['ROLE_USER'], (new Member('a@example.com', 'A', $date))->getRoles());
        $this->assertSame(['ROLE_ADMIN'], (new Member('a@example.com', 'A', $date, Role::Admin))->getRoles());

        $member = new Member('a@example.com', 'A', $date);
        $member->changeRole(Role::Owner);
        $this->assertSame(Role::Owner, $member->getRole());
        $this->assertSame(['ROLE_SUPER_ADMIN'], $member->getRoles());
    }

    public function testRegistrationDateIsConvertedToUtc(): void
    {
        $member = new Member('a@example.com', 'A', new DatePoint('2026-07-01 12:00 Europe/Paris'));

        $this->assertSame('2026-07-01T10:00:00+00:00', $member->getRegisteredAt()->format(\DATE_ATOM));
    }

    public function testAccountIsEnabledThenCanBeDisabledAndEnabledAgain(): void
    {
        $member = new Member('a@example.com', 'A', new DatePoint('2026-01-10 10:00 UTC'));
        $this->assertTrue($member->isEnabled());

        $member->disable();
        $this->assertFalse($member->isEnabled());

        $member->enable();
        $this->assertTrue($member->isEnabled());
    }

    public function testRenameAndChangePassword(): void
    {
        $member = new Member('a@example.com', 'A', new DatePoint('2026-01-10 10:00 UTC'));

        $member->rename('Alice');
        $member->changePassword('un-hash');

        $this->assertSame('Alice', $member->getName());
        $this->assertSame('un-hash', $member->getPassword());
    }

    public function testSerializedMemberDoesNotContainThePasswordHash(): void
    {
        $member = new Member('a@example.com', 'A', new DatePoint('2026-01-10 10:00 UTC'));
        $member->changePassword('$2y$13$un-hash-qui-ne-doit-pas-fuiter');

        $serialized = serialize($member);

        $this->assertStringNotContainsString('un-hash-qui-ne-doit-pas-fuiter', $serialized);
        $this->assertStringContainsString('a@example.com', $serialized);
    }

    public function testSerializedPasswordChangesWithTheHash(): void
    {
        $member = new Member('a@example.com', 'A', new DatePoint('2026-01-10 10:00 UTC'));
        $member->changePassword('premier-hash');
        $before = $member->__serialize();
        $member->changePassword('second-hash');
        $after = $member->__serialize();

        $key = "\0".Member::class."\0password";
        // Symfony ferme la session quand cette valeur change : elle doit suivre le hash, sans le contenir.
        $this->assertSame(hash('crc32c', 'premier-hash'), $before[$key]);
        $this->assertSame(hash('crc32c', 'second-hash'), $after[$key]);
        $this->assertNotSame($before[$key], $after[$key]);
    }

    public function testSerializedMemberChangesWithEmailAndRole(): void
    {
        $member = new Member('a@example.com', 'A', new DatePoint('2026-01-10 10:00 UTC'));
        $before = serialize($member);

        $member->changeEmail('b@example.com');
        $afterEmail = serialize($member);
        $member->changeRole(Role::Admin);
        $afterRole = serialize($member);

        $this->assertNotSame($before, $afterEmail);
        $this->assertNotSame($afterEmail, $afterRole);
    }
}
