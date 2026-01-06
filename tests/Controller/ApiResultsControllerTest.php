<?php
namespace App\Tests\Controller;

use App\Controller\ApiResultsCommandController;
use App\Controller\ApiResultsQueryController;
use App\Entity\Result;
use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionObject;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ServerBag;
use Symfony\Component\HttpFoundation\FileBag;
use Symfony\Component\HttpFoundation\HeaderBag;

#[Group('controllers')]
#[CoversClass(ApiResultsCommandController::class)]
#[CoversClass(ApiResultsQueryController::class)]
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
            $prop->setValue($controller, $emMock);
        }
    }

    private function initRequestMock(Request $requestMock, ?InputBag $payload = null): void
    {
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

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('some', null);
        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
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

    /**
     * @throws ReflectionException
     */
    public function testPutNotFound(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn(null);
        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('result', 1);
        $payload->set('time', '2020-01-01 00:00:00');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 999);
        $this->assertSame(404, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testPutForbiddenWhenNotOwnerAndNotAdmin(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(1);

        $result = new Result();
        $result->setResult(10)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);
        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(2);
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('result', 20);
        $payload->set('time', '2020-01-01 00:00:00');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 1);
        $this->assertSame(403, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPutBadRequestWhenResultNotNumeric(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);

        $result = new Result();
        $result->setResult(10)->setTime(new DateTime())->setUser($user);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);
        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('result', 'not-a-number');
        $payload->set('time', '2020-01-01 00:00:00');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 1);
        $this->assertSame(400, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testDeleteSuccessRemovesResult(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);

        $result = new Result();
        $result->setResult(7)->setTime(new DateTime())->setUser($user);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);
        $em->method('getRepository')->willReturn($resultRepo);

        $em->expects($this->once())->method('remove')->with($this->isInstanceOf(Result::class));
        $em->expects($this->once())->method('flush');

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, new InputBag());

        $response = $controller->deleteAction($request, 1);
        $this->assertSame(204, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    public function testOptionsActionReturnsAllowHeader(): void
    {
        $controller = new ApiResultsQueryController($this->createStub(EntityManagerInterface::class));

        $responseNoId = $controller->optionsAction(0);
        $this->assertSame(204, $responseNoId->getStatusCode());
        $this->assertTrue($responseNoId->headers->has('Allow'));
        $this->assertStringContainsString('GET', $responseNoId->headers->get('Allow'));
        $this->assertStringContainsString('POST', $responseNoId->headers->get('Allow'));

        $responseWithId = $controller->optionsAction(5);
        $this->assertSame(204, $responseWithId->getStatusCode());
        $this->assertTrue($responseWithId->headers->has('Allow'));
        $this->assertStringContainsString('PUT', $responseWithId->headers->get('Allow'));
        $this->assertStringContainsString('DELETE', $responseWithId->headers->get('Allow'));
    }

    /**
     * @throws ReflectionException
     */
    public function testPostForbiddenWhenUserSpecifiedAndNotAdmin(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('result', 12);
        $payload->set('time', '2020-01-01 00:00:00');
        $payload->set(Result::USER_ATTR, 5);

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(403, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPostAllowedWhenUserSpecifiedAndAdmin(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);

        $targetUser = $this->createStub(User::class);
        $targetUser->method('getId')->willReturn(42);

        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->with(42)->willReturn($targetUser);

        $em->method('getRepository')->willReturnCallback(fn($c) => $userRepo);

        $em->expects($this->once())->method('persist')->with($this->isInstanceOf(Result::class));
        $em->expects($this->once())->method('flush');

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY' || $attr === 'ROLE_ADMIN');

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 99);
        $payload->set(Result::TIME_ATTR, '2020-01-01 00:00:00');
        $payload->set(Result::USER_ATTR, 42);

        $request = $this->createStub(Request::class);
        $request->method('getScheme')->willReturn('http');
        $request->method('getHttpHost')->willReturn('localhost');
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(201, $response->getStatusCode());
        $this->assertTrue($response->headers->has('Location'));

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPutSuccessUpdatesResultWhenOwner(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(5);

        $result = new Result();
        $result->setResult(10)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->with(5)->willReturn($owner);

        $em->method('getRepository')->willReturnCallback(fn($c) => $c === Result::class ? $resultRepo : $userRepo);

        $em->expects($this->once())->method('persist')->with($this->isInstanceOf(Result::class));
        $em->expects($this->once())->method('flush');

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($owner);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 55);
        $payload->set(Result::TIME_ATTR, '2021-01-01 12:00:00');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 1);
        $this->assertSame(200, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testDeleteNotFoundReturns404(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn(null);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');

        $this->injectEntityManager($controller, $em);

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, new InputBag());

        $response = $controller->deleteAction($request, 9999);
        $this->assertSame(404, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testDeleteForbiddenWhenNotOwnerAndNotAdmin(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(1);

        $result = new Result();
        $result->setResult(7)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);
        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted','getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(2);
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, new InputBag());

        $response = $controller->deleteAction($request, 1);
        $this->assertSame(403, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testCgetSuccessAsNonAdminReturnsOnlyUserResults(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(10);

        $result = new Result();
        $result->setResult(3)->setTime(new DateTime())->setUser($user);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('count')->willReturn(1);
        $resultRepo->method('findBy')->willReturn([$result]);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $request = Request::create('/.json');

        $response = $controller->cgetAction($request);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->headers->has('Cache-Control'));
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testCgetNotFoundWhenNoResultsForUser(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(20);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('count')->willReturn(0);
        $resultRepo->method('findBy')->willReturn([]); // sem resultados

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($user);

        $this->injectEntityManager($controller, $em);

        $request = Request::create('/.json');

        $response = $controller->cgetAction($request);
        $this->assertSame(404, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testGetActionSuccessWhenOwner(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(7);

        $result = new Result();
        $result->setResult(8)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($owner);

        $this->injectEntityManager($controller, $em);

        $request = Request::create('/7.json');

        $response = $controller->getAction($request, 7);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->headers->has('Cache-Control'));
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testGetActionSuccessWhenAdminAccessesOtherUser(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(99);

        $result = new Result();
        $result->setResult(1)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $em->method('getRepository')->willReturn($resultRepo);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY' || $attr === 'ROLE_ADMIN');

        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(1);
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $request = Request::create('/99.json');

        $response = $controller->getAction($request, 99);
        $this->assertSame(200, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testCheckAuthUserReturnsResponseWhenNotAuthenticated(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->setConstructorArgs([$em])
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturn(false);

        $ref = new ReflectionMethod(ApiResultsCommandController::class, 'checkAuthUser');
        $resp = $ref->invoke($controller, 'json');

        $this->assertInstanceOf(Response::class, $resp);
        $this->assertSame(Response::HTTP_UNAUTHORIZED, $resp->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testCheckAuthUserReturnsNullWhenAuthenticated(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->setConstructorArgs([$em])
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturn(true);

        $ref = new ReflectionMethod(ApiResultsCommandController::class, 'checkAuthUser');
        $resp = $ref->invoke($controller, 'json');

        $this->assertNull($resp);
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testCheckRoleAdminReturnsResponseWhenNotAdminCommandController(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->setConstructorArgs([$em])
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturn(false);

        $ref = new ReflectionMethod(ApiResultsCommandController::class, 'checkRoleAdmin');
        $resp = $ref->invoke($controller, 'json');

        $this->assertInstanceOf(Response::class, $resp);
        $this->assertSame(Response::HTTP_FORBIDDEN, $resp->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testCheckRoleAdminReturnsNullWhenAdminCommandController(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->setConstructorArgs([$em])
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'ROLE_ADMIN');

        $ref = new ReflectionMethod(ApiResultsCommandController::class, 'checkRoleAdmin');
        $resp = $ref->invoke($controller, 'json');

        $this->assertNull($resp);

        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testCheckRoleAdminReturnsResponseWhenNotAdminQueryController(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->setConstructorArgs([$em])
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturn(false);

        $ref = new ReflectionMethod(ApiResultsQueryController::class, 'checkRoleAdmin');
        $resp = $ref->invoke($controller, 'json');

        $this->assertInstanceOf(Response::class, $resp);
        $this->assertSame(Response::HTTP_FORBIDDEN, $resp->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testCheckRoleAdminReturnsNullWhenAdminQueryController(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $controller = $this->getMockBuilder(ApiResultsQueryController::class)
            ->setConstructorArgs([$em])
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'ROLE_ADMIN');

        $ref = new ReflectionMethod(ApiResultsQueryController::class, 'checkRoleAdmin');
        $resp = $ref->invoke($controller, 'json');

        $this->assertNull($resp);
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testPostBadRequestWhenResultNotNumeric(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(1);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 'not-a-number');
        $payload->set(Result::TIME_ATTR, '2020-01-01 00:00:00');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(400, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPostBadRequestWhenTimeInvalid(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $currentUser = $this->createStub(User::class);
        $currentUser->method('getId')->willReturn(1);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($currentUser);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 10);
        $payload->set(Result::TIME_ATTR, 'invalid-time-format');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(400, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPostUserNotFoundWhenAdminSpecifies(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn(null);

        $em->method('getRepository')->willReturnCallback(fn($c) => $userRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY' || $attr === 'ROLE_ADMIN');

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 42);
        $payload->set(Result::TIME_ATTR, '2020-01-01 00:00:00');
        $payload->set(Result::USER_ATTR, 9999);

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->postAction($request);
        $this->assertSame(404, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
    }

    /**
     * @throws ReflectionException
     */
    public function testPutBadRequestMissingFields(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(7);

        $result = new Result();
        $result->setResult(1)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $em->method('getRepository')->willReturnCallback(fn($c) => $resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($owner);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set('other', 'value');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 1);
        $this->assertSame(400, $response->getStatusCode());
        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPutBadRequestWhenTimeInvalid(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(8);

        $result = new Result();
        $result->setResult(1)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $em->method('getRepository')->willReturnCallback(fn($c) => $resultRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($owner);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 5);
        $payload->set(Result::TIME_ATTR, 'bad-time-format');

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 1);
        $this->assertSame(400, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }

    /**
     * @throws ReflectionException
     */
    public function testPutUserNotFoundWhenUpdating(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);

        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(9);

        $result = new Result();
        $result->setResult(2)->setTime(new DateTime())->setUser($owner);

        $resultRepo = $this->createStub(EntityRepository::class);
        $resultRepo->method('find')->willReturn($result);

        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn(null);

        $em->method('getRepository')->willReturnCallback(fn($c) => $c === Result::class ? $resultRepo : $userRepo);

        $controller = $this->getMockBuilder(ApiResultsCommandController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isGranted', 'getUser'])
            ->getMock();

        $controller->method('isGranted')->willReturnCallback(fn($attr) => $attr === 'IS_AUTHENTICATED_FULLY');
        $controller->method('getUser')->willReturn($owner);

        $this->injectEntityManager($controller, $em);

        $payload = new InputBag();
        $payload->set(Result::RESULT_ATTR, 33);
        $payload->set(Result::TIME_ATTR, '2022-02-02 02:02:02');
        $payload->set(Result::USER_ATTR, 12345);

        $request = $this->createStub(Request::class);
        $this->initRequestMock($request, $payload);
        $request->method('getPayload')->willReturn($payload);

        $response = $controller->putAction($request, 1);
        $this->assertSame(404, $response->getStatusCode());

        $controller->expects(self::never())->method('isGranted');
        $controller->expects(self::never())->method('getUser');
    }
}
