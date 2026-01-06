<?php

namespace App\Controller;

use App\Dtos\ResultDto;
use App\Entity\Result;
use App\Utility\Utils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Class ApiResultsQueryController
 *
 * @package App\Controller
 */
#[Route(
    path: ApiResultsQueryInterface::RUTA_API,
    name: 'api_results_'
)]
class ApiResultsQueryController extends AbstractController implements ApiResultsQueryInterface
{
    private const string ROLE_ADMIN = 'ROLE_ADMIN';
    private const string HEADER_CACHE_CONTROL = 'Cache-Control';
    private const string HEADER_ALLOW = 'Allow';

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @see ApiResultsQueryController::cgetAction()
     *
     * @throws JsonException
     */
    #[Route(
        path: ".{_format}",
        name: 'cget',
        requirements: [
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => 'json' ],
        methods: [ Request::METHOD_GET, Request::METHOD_HEAD ],
    )]
    public function cgetAction(Request $request): Response
    {
        $format = Utils::getFormat($request);
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        $order = strtolower($request->query->get('order', 'asc'));

        if (!in_array($order, ['asc', 'desc'])) {
            $order = 'asc';
        }

        $page = (int) $request->query->get('page', 1);
        $limit = (int) $request->query->get('limit', 10); // Limite padrão de 10 resultados por página
        $offset = ($page - 1) * $limit;
        $count = 0;

        $isAdmin = $this->checkRoleAdmin($format);

        if ($isAdmin == null) {
            $count = $this->entityManager
                ->getRepository(Result::class)
                ->count([]);
            $results = $this->entityManager
                ->getRepository(Result::class)
                ->findBy([], ['id' => $order], $limit, $offset);
        } else {
            $count = $this->entityManager
                ->getRepository(Result::class)
                ->count(['user' => $this->getUser()]);
            $results = $this->entityManager
                ->getRepository(Result::class)
                ->findBy(['user' => $this->getUser()],['id' => $order], $limit, $offset);
        }

        if (empty($results)) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);    // 404
        }

        return Utils::apiResponse(
            Response::HTTP_OK,
            ($request->isMethod(Request::METHOD_GET))
                ? [
                    'results' => array_map(fn ($u) =>  ['result' => $u], ResultDto::createFromResultArray($results)),
                    'page' => $page,
                    'limit' => $limit,
                    'count' => $count
                ]
                : null,
            $format,
            [
                self::HEADER_CACHE_CONTROL => 'private'
            ]
        );
    }

    /**
     * @see ApiResultsQueryController::getAction()
     *
     * @throws JsonException
     */
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'get',
        requirements: [
            "resultId" => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => 'json' ],
        methods: [ Request::METHOD_GET, Request::METHOD_HEAD ],
    )]
    public function getAction(Request $request, int $resultId): Response
    {
        $format = Utils::getFormat($request);
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        /** @var Result $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($resultId);

        if (!$result instanceof Result) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);    // 404
        }
        $isAdmin = $this->checkRoleAdmin($format);

        if ($result->getUserId() !== $this->getUser()->getId() && $isAdmin != null) {
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        return Utils::apiResponse(
            Response::HTTP_OK,
            ($request->isMethod(Request::METHOD_GET))
                ? [ Result::RESULT_ATTR => new ResultDto($result) ]  // GET method
                : null,                         // HEAD method
            $format,
            [
                self::HEADER_CACHE_CONTROL => 'private',
            ]
        );
    }



    /**
     * @see ApiResultsQueryController::optionsAction()
     */
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'options',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ 'resultId' => 0, '_format' => 'json' ],
        methods: [ Request::METHOD_OPTIONS ],
    )]
    public function optionsAction(?int $resultId): Response
    {
        $methods = $resultId !== 0
            ? [ Request::METHOD_GET, Request::METHOD_PUT, Request::METHOD_DELETE ]
            : [ Request::METHOD_GET, Request::METHOD_POST ];
        $methods[] = Request::METHOD_OPTIONS;

        return new Response(
            null,
            Response::HTTP_NO_CONTENT,
            [
                self::HEADER_ALLOW => implode(',', $methods),
                self::HEADER_CACHE_CONTROL => 'public, inmutable'
            ]
        );
    }

    private function checkRoleAdmin(string $format): ?Response
    {
        if (!$this->isGranted(self::ROLE_ADMIN)) {
            return Utils::errorMessage(
                Response::HTTP_FORBIDDEN,
                'FORBIDDEN: you don\'t have permission to access',
                $format
            );
        }

        return null;
    }
}
