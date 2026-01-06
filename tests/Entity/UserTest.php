<?php

/**
 * @category TestEntities
 * @package  App\Tests\Entity
 * @license  https://opensource.org/licenses/MIT MIT License
 * @link     https://miw.etsisi.upm.es/ E.T.S. de Ingeniería de Sistemas Informáticos
 */

namespace App\Tests\Entity;

use App\Entity\User;
use Doctrine\Common\Collections\Collection;
use Exception;
use Faker\Factory as FakerFactoryAlias;
use Faker\Generator as FakerGeneratorAlias;
use PHPUnit\Framework\Attributes\{ CoversClass, Group };
use PHPUnit\Framework\TestCase;

#[Group('entities')]
#[CoversClass(User::class)]
class UserTest extends TestCase
{
    protected static User $usuario;

    private static FakerGeneratorAlias $faker;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     */
    public static function setUpBeforeClass(): void
    {
        self::$usuario = new User();
        self::$faker = FakerFactoryAlias::create('es_ES');
    }

    /**
     * Implement testConstructor().
     *
     * @return void
     */
    public function testConstructor(): void
    {
        $n_usuario = new User();
        self::assertEmpty($n_usuario->getUserIdentifier());
        self::assertEmpty($n_usuario->getEmail());
        self::assertSame(0, $n_usuario->getId());
        self::assertContains(
            'ROLE_USER',
            $n_usuario->getRoles()
        );
    }

    /**
     * Implement testGetId().
     *
     * @return void
     */
    public function testGetId(): void
    {
        self::assertSame(
            expected: 0,
            actual: self::$usuario->getId()
        );
    }

    /**
     * Implements testGetSetEmail().
     *
     * @throws Exception
     * @return void
     */
    public function testGetSetEmail(): void
    {
        $userEmail = self::$faker->email();
        self::$usuario->setEmail($userEmail);
        self::assertSame(
            $userEmail,
            self::$usuario->getEmail()
        );
    }

    /**
     * Implements testGetSetPassword().
     *
     * @return void
     * @throws Exception
     */
    public function testGetSetPassword(): void
    {
        $password = self::$faker->password(minLength: 20);
        self::$usuario->setPassword($password);
        self::assertSame(
            $password,
            self::$usuario->getPassword()
        );
    }

    /**
     * Implement testGetSetRoles().
     *
     * @return void
     */
    public function testGetSetRoles(): void
    {
        self::assertContains(
            'ROLE_USER',
            self::$usuario->getRoles()
        );
        $role = self::$faker->word();
        self::$usuario->setRoles([ $role ]);
        self::assertContains(
            $role,
            self::$usuario->getRoles()
        );
    }

    public function testCreateFromPayloadAndJsonSerialize(): void
    {
        $payload = ['id' => 42, 'roles' => ['ROLE_ADMIN']];
        $user = User::createFromPayload('admin@example.org', $payload);

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame(42, $user->getId());
        $this->assertSame('admin@example.org', $user->getUserIdentifier());

        $json = $user->jsonSerialize();
        $this->assertArrayHasKey('Id', $json);
        $this->assertSame(42, $json['Id']);
        $this->assertArrayHasKey('email', $json);
        $this->assertSame('admin@example.org', $json['email']);
        $this->assertArrayHasKey('roles', $json);
        $this->assertContains('ROLE_ADMIN', $json['roles']);
        $this->assertContains('ROLE_USER', $json['roles']); // garantia de ROLE_USER sempre presente
    }

    public function testUpgradePasswordIsNoop(): void
    {
        $user = new User('u@e', 'oldhash');
        $this->assertSame('oldhash', $user->getPassword());

        $user->upgradePassword($user, 'newhash');
        $this->assertSame('oldhash', $user->getPassword());
    }

    public function testGetResultsReturnsCollectionInitiallyEmpty(): void
    {
        $user = new User();
        $results = $user->getResults();

        $this->assertCount(0, $results);
    }
}
