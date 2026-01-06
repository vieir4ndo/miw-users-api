<?php
namespace App\Tests\Controller;

use App\Controller\ApiResultsCommandController;
use App\Controller\ApiResultsQueryController;
use App\Entity\Result;
use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use ReflectionException;
use ReflectionObject;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\ServerBag;
use Symfony\Component\HttpFoundation\FileBag;
use Symfony\Component\HttpFoundation\HeaderBag;

#[Group('controllers')]
#[CoversClass(ApiResultsCommandController::class)]
class ApiResultsControllerTest extends BaseTestCase
{
    /**
     * @throws ReflectionException
     */
    private function injectEntityManager(object & $controller, $emMock): void
    {
        $parent = get_parent_class($controller) ?: get_class($controller);
        $ref = new ReflectionClass($parent);

        if ($ref->hasProperty('entityManager')) {
            $prop = $ref->getProperty('entityManager');
            //$prop->setAccessible(true);
            $prop->setValue($controller, $emMock);
            return;
        }

        if ($ref->hasMethod('__construct')) {
            $ctor = $ref->getMethod('__construct');
            $params = $ctor->getParameters();
            $args = [];

            foreach ($params as $p) {
                $type = $p->getType();
                if ($type && !$type->isBuiltin() && $type->getName() === EntityManagerInterface::class) {
                    $args[] = $emMock;
                } elseif ($p->isDefaultValueAvailable()) {
                    $args[] = $p->getDefaultValue();
                } else {
                    $args[] = null;
                }
            }

            $controller = $ref->newInstanceArgs($args);
            return;
        }

        $refMock = new ReflectionObject($controller);
        if ($refMock->hasProperty('entityManager')) {
            $prop = $refMock->getProperty('entityManager');
            //$prop->setAccessible(true);
            $prop->setValue($controller, $emMock);
        }
    }

    private function initRequestMock(Request $requestMock, ?InputBag $payload = null): void
    {
        // tipos corretos para evitar TypeError em propriedades tipadas
        $requestMock->attributes = new ParameterBag();
        $requestMock->request = $payload ?? new InputBag();
        $requestMock->query = new InputBag();
        $requestMock->server = new ServerBag();
        $requestMock->cookies = new InputBag(); // corrigido para InputBag
        $requestMock->files = new FileBag();
        $requestMock->headers = new HeaderBag();
    }

    /**
     * @throws ReflectionException
     */
    public function testPostUnauthorized(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => false);

        $this->injectEntityManager($controller, $em);

        $request = $this->createStub(Request::class);
        // garantir payload concreto para evitar tentativa de mock de InputBag
        $payload = new InputBag();
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(401, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testPostBadRequestMissingFields(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        // authenticated; simulate not admin
        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        // payload missing required keys
        $payload = new InputBag();
        $payload->set('some', null);
        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        // stub explícito de getPayload para retornar a instância concreta
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(400, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPostSuccessCreatesResultForCurrentUser(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);

        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(1);

        // mock compatível com o type-hint de getRepository()
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->with(1)->willReturn($currentUser);

        $em->method('getRepository')->willReturn($userRepo);

        $em->expects($this->once())->method('persist')->with($this->isInstanceOf(Result::class));
        $em->expects($this->once())->method('flush');

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        // authenticated, not admin
        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('result', 12);
        $payload->set('time', '2020-01-01 00:00:00');

        $request = $this->createStub(Request::class);
        $request->method('getScheme')->willReturn('http');
        $request->method('getHttpHost')->willReturn('localhost');
        $this->initRequestMock($request, $payload);
        // stub explícito de getPayload para retornar a instância concreta
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertTrue($response->headers->has('Location'));
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser')->willReturn($currentUser);
    }

    /**
     * @throws ReflectionException
     */
    public function testCgetUnauthorized(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => false);
        $this->injectEntityManager($controller, $em);

        $request = Request::create('/?_format=json');

        $response = $controller->cgetAction($request);
        $this->assertSame(401, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testGetActionNotFound(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn(null);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $this->injectEntityManager($controller, $em);

        $request = Request::create('/1.json');

        $response = $controller->getAction($request, 1);
        $this->assertSame(404, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testGetActionForbiddenWhenNotOwnerAndNotAdmin(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $result = new Result();
        $userOwner = $this->createStub(User::class);
        $userOwner->method('getId')->willReturn(1);
        $result->setResult(10)->setTime(new DateTime())->setUser($userOwner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(2);
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $request = Request::create('/1.json');

        $response = $controller->getAction($request, 1);

        $this->assertSame(403, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser')->willReturn($userOwner);
    }

    /**
     * @throws ReflectionException
     */
    public function testCgetSuccessAsAdminReturnsResults(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);

        $result = new Result();
        $result->setResult(5)->setTime(new DateTime())->setUser($user);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('count')->willReturn(1);
        $resultRepo->method('findBy')->willReturn([$result]);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY' || $attr === 'ROLE_ADMIN');
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $request = Request::create('/.json');

        $response = $controller->cgetAction($request);
        $this->assertSame(200, $response->getStatusCode());

        $this->assertTrue($response->headers->has('Cache-Control'));
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser')->willReturn($user);
    }
}
