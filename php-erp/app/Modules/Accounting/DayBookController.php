<?php
declare(strict_types=1);

namespace Erp\Modules\Accounting;

use Erp\Core\Config;
use Erp\Core\Database;
use Erp\Core\Http\Request;
use Erp\Core\Http\Response;
use Erp\Core\Security\AccessDeniedException;
use Erp\Core\Security\AuthenticationRequiredException;
use Erp\Core\Security\AuthService;
use Erp\Core\Security\Authorization;
use InvalidArgumentException;
use PDOException;
use Throwable;

final class DayBookController
{
    public function __construct(private readonly Config $config) {}

    public function index(Request $request, array $params): Response
    {
        try {
            $pdo = Database::connection($this->config);
            $user = (new AuthService($pdo))->currentUser();
            if (!$user) throw new AuthenticationRequiredException('Sign in to read the Day Book.');
            $result = (new DayBookRepository($pdo, $this->config->timezone()))->search($request->query(), $user, new Authorization($pdo, $user));
            return Response::json(['ok'=>true] + $result);
        } catch (AccessDeniedException $error) {
            return Response::json(['ok'=>false,'error'=>$error->getMessage()], 403);
        } catch (AuthenticationRequiredException $error) {
            return Response::json(['ok'=>false,'error'=>$error->getMessage()], 401);
        } catch (InvalidArgumentException $error) {
            return Response::json(['ok'=>false,'error'=>$error->getMessage()], 422);
        } catch (PDOException $error) {
            error_log('Day Book database error: '.$error->getMessage());
            return Response::json(['ok'=>false,'error'=>'Day Book could not be loaded.'], 500);
        } catch (Throwable $error) {
            error_log('Day Book request failed: '.$error->getMessage());
            return Response::json(['ok'=>false,'error'=>'Day Book could not be loaded.'], 500);
        }
    }
}
