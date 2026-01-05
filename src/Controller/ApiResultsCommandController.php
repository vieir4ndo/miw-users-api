<?php

namespace App\Controller;

use App\Entity\Result;
use App\Entity\User;
use App\Utility\Utils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;

/**
 * Class ApiUsersController
 *
 * @package App\Controller
 */
#[OA\Info(
    title: '🏛️ MiW REST api',
    description: '[UPM] MiW REST api',
    version: '2.1.5'
)]

#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'JWT authorization header using the Bearer scheme. Example: "Authorization: Bearer {token}"'
)]

#[OA\Server(
    url: 'http://127.0.0.1:8000/api/v1',
    description: 'MiW Production server (uses live data)'
)]

#[Route(
    path: ApiResultsQueryInterface::RUTA_API,
    name: 'api_results_'
)]

class ApiResultsCommandController extends AbstractController implements ApiResultsCommandInterface
{
    private const string ROLE_ADMIN = 'ROLE_ADMIN';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    )
    {
    }

    #[OA\Post(
        path: ApiResultsQueryInterface::RUTA_API . '.{_format}',
        summary: 'Create Result',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            description: 'The data to be submitted.',
            required: true,
            content: [
                new OA\JsonContent(
                    required: ['result', 'time'],
                    properties: [
                        new OA\Property(property: 'result', type: 'integer', example: 10),
                        new OA\Property(property: 'time', type: 'string', example: "2025-01-30T14:30:00"),
                        new OA\Property(property: 'user_id', type: 'integer', example: 1),
                    ],
                    type: 'object'
                )
            ]
        ),
        tags: ['Results'],
        responses: [
            new OA\Response(response: 400, description: 'Bad Request'),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 201, description: 'Created'),
        ]
    )]
    #[Route(
        path: ".{_format}",
        name: 'post',
        requirements: [
            '_format' => "json|xml"
        ],
        defaults: ['_format' => null],
        methods: [Request::METHOD_POST],
    )]
    public function postAction(Request $request): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        $isAdmin = $this->checkRoleAdmin($format);

        $postData = $request->getPayload();
        if (!in_array(Result::RESULT_ATTR, $postData->keys(), true) ||
            !in_array(Result::TIME_ATTR, $postData->keys(), true) ||
            empty($postData->get(Result::RESULT_ATTR)) || empty($postData->get(Result::TIME_ATTR))) {
            return Utils::errorMessage(Response::HTTP_BAD_REQUEST, "Missing paramethers", $format);
        }

        if (in_array(Result::USER_ATTR, $postData->keys(), true) && $isAdmin != null) {
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        $user_exist = !empty($postData->get(Result::USER_ATTR)) ? $this->entityManager
            ->getRepository(User::class)
            ->find($postData->get(Result::USER_ATTR)) :
            $this->entityManager->getRepository(User::class)
                ->find($this->getUser()->getId());

        if ($user_exist == null) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, 'User not found to link with result', $format);
        }

        $result = new Result();
        $result->setResult($postData->get(Result::RESULT_ATTR));
        $result->setTime(new \DateTime($postData->get(Result::TIME_ATTR)));
        $result->setUser($user_exist);

        $this->entityManager->persist($result);
        $this->entityManager->flush();

        return Utils::apiResponse(
            Response::HTTP_CREATED,
            [Result::RESULT_ATTR => $result],
            $format,
            [
                'Location' => $request->getScheme() . '://' . $request->getHttpHost() .
                    ApiResultsQueryInterface::RUTA_API . '/' . $result->getId(),
            ]
        );
    }

    /**
     * @throws JsonException
     * @see ApiResultsCommandInterface::putAction()
     *
     */
    #[OA\Put(
        path: ApiResultsQueryInterface::RUTA_API . "/{resultId}.{_format}",
        summary: 'Update Result',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            description: 'The data to be submitted.',
            required: true,
            content: [
                new OA\JsonContent(
                    required: ['result', 'time'],
                    properties: [
                        new OA\Property(property: 'result', type: 'integer', example: 10),
                        new OA\Property(property: 'time', type: 'string', example: "2025-01-30T14:30:00"),
                        new OA\Property(property: 'user_id', type: 'integer', example: 1),
                    ],
                    type: 'object'
                )
            ]
        ),
        tags: ['Results'],
        parameters: [
            new OA\Parameter(
                name: "resultId",
                description: "Numeric ID of the result",
                in: "path",
                required: true,
                schema: new OA\Schema(
                    type: "integer",
                    format: "int64"
                )
            )
        ],
        responses: [
            new OA\Response(response: 400, description: 'Bad Request'),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not Found'),
            new OA\Response(response: 200, description: 'OK'),
        ]
    )]
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'put',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: ['_format' => null],
        methods: [Request::METHOD_PUT],
    )]
    public function putAction(Request $request, int $resultId): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        /** @var Result $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($resultId);

        if (!$result instanceof Result) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);
        }

        $isAdmin = $this->checkRoleAdmin($format);
        if ($this->getUser()->getId() != $result->getUser()->getId() && $isAdmin != null) {
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        $postData = $request->getPayload();

        if (!in_array(Result::RESULT_ATTR, $postData->keys(), true) ||
            !in_array(Result::TIME_ATTR, $postData->keys(), true) ||
            empty($postData->get(Result::RESULT_ATTR)) || empty($postData->get(Result::TIME_ATTR))) {
            return Utils::errorMessage(Response::HTTP_BAD_REQUEST, "Missing paramethers", $format);
        }

        $user_exist = !empty($postData->get(Result::USER_ATTR)) ? $this->entityManager
            ->getRepository(User::class)
            ->find($postData->get(Result::USER_ATTR)) :
            $this->entityManager->getRepository(User::class)
                ->find($this->getUser()->getId());

        if ($user_exist == null) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, 'User not found to link with result', $format);
        }

        $result->setResult($postData->get(Result::RESULT_ATTR));
        $result->setTime(new \DateTime($postData->get(Result::TIME_ATTR)));
        $result->setUser($user_exist);

        $this->entityManager->persist($result);
        $this->entityManager->flush();

        return Utils::apiResponse(
            200,
            [Result::RESULT_ATTR => $result],
            $format
        );
    }

    /**
     * @see ApiResultsCommandInterface::deleteAction()
     */
    #[OA\Delete(
        path: ApiResultsQueryInterface::RUTA_API . "/{resultId}.{_format}",
        summary: 'Delete Result',
        security: [['bearerAuth' => []]],
        tags: ['Results'],
        parameters: [
            new OA\Parameter(
                name: "resultId",
                description: "Numeric ID of the result",
                in: "path",
                required: true,
                schema: new OA\Schema(
                    type: "integer",
                    format: "int64"
                )
            )
        ],
        responses: [
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not Found'),
            new OA\Response(response: 204, description: 'No Content'),
        ]
    )]
    #[Route(
        path: "/{resultId}.{_format}",
        name: 'delete',
        requirements: [
            'resultId' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: ['_format' => null],
        methods: [Request::METHOD_DELETE],
    )]
    public function deleteAction(Request $request, int $resultId): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        /** @var Result $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($resultId);

        if (!$result instanceof Result) {
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);
        }

        $isAdmin = $this->checkRoleAdmin($format);
        if ($this->getUser()->getId() != $result->getUser()->getId() && $isAdmin != null) {
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        $this->entityManager->remove($result);
        $this->entityManager->flush();

        return Utils::apiResponse(Response::HTTP_NO_CONTENT);
    }

    private function checkAuthUser(string $format): ?Response
    {
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage(
                Response::HTTP_UNAUTHORIZED,
                'UNAUTHORIZED: Invalid credentials.',
                $format
            );
        }

        return null;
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
