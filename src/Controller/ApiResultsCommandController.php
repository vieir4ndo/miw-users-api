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

/**
 * Class ApiUsersController
 *
 * @package App\Controller
 */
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
            return Utils::errorMessage(Response::HTTP_UNPROCESSABLE_ENTITY, null, $format);
        }

        if (in_array(Result::USER_ATTR, $postData->keys(), true) && $isAdmin != null){
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        $user_exist = !empty($postData->get(Result::USER_ATTR)) ? $this->entityManager
            ->getRepository(User::class)
            ->find($postData->get(Result::USER_ATTR)) :
            $this->entityManager->getRepository(User::class)
                ->find($this->getUser()->getId());

        if ($user_exist == null) {    // 400 - Bad Request
            return Utils::errorMessage(Response::HTTP_BAD_REQUEST, null, $format);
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

    public function putAction(Request $request, int $id): Response
    {
        // TODO: Implement putAction() method.
        throw new NotImplementedException();
    }

    /**
     * @see ApiResultsCommandInterface::deleteAction()
     */
    #[Route(
        path: "/{id}.{_format}",
        name: 'delete',
        requirements: [
            'id' => "\d+",
            '_format' => "json|xml"
        ],
        defaults: [ '_format' => null ],
        methods: [Request::METHOD_DELETE],
    )]
    public function deleteAction(Request $request, int $id): Response
    {
        $format = Utils::getFormat($request);
        if ($response = $this->checkAuthUser($format)) {
            return $response;
        }

        /** @var Result $result */
        $result = $this->entityManager
            ->getRepository(Result::class)
            ->find($id);

        if (!$result instanceof Result) {   // 404 - Not Found
            return Utils::errorMessage(Response::HTTP_NOT_FOUND, null, $format);
        }

        $isAdmin = $this->checkRoleAdmin($format);
        if ($this->getUser()->getId() != $result->getUser()->getId() && $isAdmin != null){
            return Utils::errorMessage(Response::HTTP_FORBIDDEN, null, $format);
        }

        $this->entityManager->remove($result);
        $this->entityManager->flush();

        return Utils::apiResponse(Response::HTTP_NO_CONTENT);
    }

    private function checkAuthUser(string $format): ?Response
    {
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return Utils::errorMessage( // 401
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
            return Utils::errorMessage( // 403
                Response::HTTP_FORBIDDEN,
                'FORBIDDEN: you don\'t have permission to access',
                $format
            );
        }

        return null;
    }
}
