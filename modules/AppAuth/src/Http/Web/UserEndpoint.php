<?php

declare(strict_types=1);

namespace Modules\AppAuth\Http\Web;

use Modules\AppAuth\Models\User;
use Capability\ForgeRouter\Http\Attributes\UseMiddleware;
use Capability\ForgeRouter\Http\Request;
use Capability\ForgeRouter\Http\Response;
use Capability\ForgeRouter\Routing\Endpoint;
use Capability\ForgeRouter\Attributes\Routable;
use Modules\AppAuth\Exceptions\UserNotFoundException;
use Capability\ForgeRouter\Traits\ResponseHelper;
use Capability\ForgeRouter\Traits\PaginationHelper;

#[Routable]
#[UseMiddleware('web')]
final class UserEndpoint
{
    use ResponseHelper;
    use PaginationHelper;

    public function __construct()
    {
    }

    #[Endpoint('/users')]
    public function index(Request $request): Response
    {
        $paginationParams = $this->getPaginationParams($request);

        $result = User::paginate(
            $paginationParams['page'],
            $paginationParams['limit'],
            $paginationParams['column'],
            $paginationParams['direction'],
            $paginationParams['search']
        );

        return $this->apiResponse($result['data'])
            ->withMeta($result['meta']);
    }

    #[Endpoint('/users/{id}')]
    public function show(Request $request, string $id): Response
    {
        $userId = (int) $id;
        try {
            $user = User::findById($userId);
            return $this->apiResponse($user);
        } catch (UserNotFoundException $e) {
            return $this->apiError('User not found', 404);
        }
    }

    #[Endpoint('/users/export')]
    public function export(Request $request): Response
    {
        $data = [];
        return $this->csvResponse($data, 'users_export.csv');
    }
}
