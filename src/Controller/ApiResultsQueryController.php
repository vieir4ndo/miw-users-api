<?php

namespace App\Controller;

use App\Entity\Result;
use App\Utility\Utils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;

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
    #[OA\Get(
        path: ApiResultsQueryInterface::RUTA_API . '.{_format}',
        summary: 'Get Results',
        security: [['bearerAuth' => []]],
        tags: ['Results'],
        parameters: [
            new OA\Parameter(
                name: "sort",
                description: "Sort order of the results ASC / DESC",
                in: "path",
                required: false,
                schema: new OA\Schema(
                    type: "string",
                    format: "string",
                )
            ),
            new OA\Parameter(
                name: "limit",
                description: "Maximum number of results",
                in: "path",
                required: false,
                schema: new OA\Schema(
                    type: "integer",
                    format: "integer",
                )
            ),
            new OA\Parameter(
                name: "page",
                description: "Page number",
                in: "path",
                required: false,
                schema: new OA\Schema(
                    type: "integer",
                    format: "integer",
                )
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "OK"),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    #[OA\Head(
        path: ApiResultsQueryInterface::RUTA_API . '.{_format}',
        summary: 'Get Results',
        security: [['bearerAuth' => []]],
        tags: ['Results'],
        parameters: [
            new OA\Parameter(
                name: "sort",
                description: "Sort order of the results ASC / DESC",
                in: "path",
                required: false,
                schema: new OA\Schema(
                    type: "string",
                    format: "string",
                )
            ),
            new OA\Parameter(
                name: "limit",
                description: "Maximum number of results",
                in: "path",
                required: false,
                schema: new OA\Schema(
                    type: "integer",
                    format: "integer",
                )
            ),
            new OA\Parameter(
                name: "page",
                description: "Page number",
                in: "path",
                required: false,
                schema: new OA\Schema(
                    type: "integer",
                    format: "integer",
                )
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "OK"),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    #[Route(
        path: ".{_format}/{sort?id}",
        name: 'cget',
        requirements: [
            'sort' => "id",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => 'json', 'sort' => 'id' ],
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

        $order = strval($request->attributes->get('sort'));

        $page = (int) $request->query->get('page', 1);
        $limit = (int) $request->query->get('limit', 10); // Limite padrão de 10 resultados por página
        $offset = ($page - 1) * $limit;

        $isAdmin = $this->checkRoleAdmin($format);

        if ($isAdmin !== null) {
            $results = $this->entityManager
                ->getRepository(Result::class)
                ->findBy([], [$order => 'ASC'], $limit, $offset);
        } else {
            $results = $this->entityManager
                ->getRepository(Result::class)
                ->findBy(['user' => $this->getUser()], [$order => 'ASC'], $limit, $offset);
        }

        if (empty($results)) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);    // 404
        }

        return Utils::apiResponse(
            Response::HTTP_OK,
            ($request->isMethod(Request::METHOD_GET))
                ? [ 'results' => array_map(fn ($u) =>  ['results' => $u], $results) ]  // GET method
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
    #[OA\Get(
        path: ApiResultsQueryInterface::RUTA_API . '/{resultId}.{_format}',
        summary: 'Get Result',
        security: [['bearerAuth' => []]],
        tags: ['Results'],
        responses: [
            new OA\Response(response: 200, description: "OK"),
            new OA\Response(response: 404, description: 'Not Found'),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    #[OA\Head(
        path: ApiResultsQueryInterface::RUTA_API . '/{resultId}.{_format}',
        summary: 'Get Head Result',
        security: [['bearerAuth' => []]],
        tags: ['Results'],
        responses: [
            new OA\Response(response: 200, description: "OK"),
            new OA\Response(response: 404, description: 'Not Found'),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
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

        if ($result->getUser()->getId() !== $this->getUser()->getId() && $isAdmin != null) {
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        return Utils::apiResponse(
            Response::HTTP_OK,
            ($request->isMethod(Request::METHOD_GET))
                ? [ Result::RESULT_ATTR => $result ]  // GET method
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
    #[OA\Options(
        path: ApiResultsQueryInterface::RUTA_API . '/{resultId}.{_format}',
        summary: 'Options Result',
        security: [['bearerAuth' => []]],
        tags: ['Results'],
        responses: [
            new OA\Response(response: 204, description: "No Content"),
        ]
    )]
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
