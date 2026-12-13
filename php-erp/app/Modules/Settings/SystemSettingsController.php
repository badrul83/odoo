<?php
declare(strict_types=1);

namespace Erp\Modules\Settings;

use Erp\Core\Config;
use Erp\Core\Database;
use Erp\Core\Http\Request;
use Erp\Core\Http\Response;
use Erp\Core\Security\AccessDeniedException;
use Erp\Core\Security\AuthenticationRequiredException;
use Erp\Core\Security\AuthService;
use Erp\Core\Security\Authorization;
use Erp\Core\Security\Session;
use Erp\Core\Security\UserContext;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class SystemSettingsController
{
    public function __construct(private readonly Config $config)
    {
    }

    public function show(Request $request, array $params): Response
    {
        return $this->run('settings.read', static fn (UserContext $user, Authorization $auth, SystemSettingsRepository $repository): Response => Response::json(['ok' => true, 'settings' => $repository->get(), 'inventory_schema' => InventorySettingsSchema::sections()]));
    }

    public function update(Request $request, array $params): Response
    {
        if (!Session::verifyCsrf($request->header('x-csrf-token'))) return Response::json(['ok' => false, 'error' => 'Your session expired. Reload the page and try again.'], 419);
        return $this->run('settings.write', static function (UserContext $user, Authorization $auth, SystemSettingsRepository $repository) use ($request): Response {
            return Response::json(['ok' => true, 'settings' => $repository->save($request->input(), $user->id), 'inventory_schema' => InventorySettingsSchema::sections()]);
        });
    }

    public function showInventory(Request $request, array $params): Response
    {
        return $this->run('inventory.read', static fn (UserContext $user, Authorization $auth, SystemSettingsRepository $repository): Response => Response::json([
            'ok' => true,
            'settings' => $repository->get()['inventory_settings'],
            'schema' => InventorySettingsSchema::sections(),
        ]));
    }

    public function updateInventory(Request $request, array $params): Response
    {
        if (!Session::verifyCsrf($request->header('x-csrf-token'))) return Response::json(['ok' => false, 'error' => 'Your session expired. Reload the page and try again.'], 419);
        return $this->run('inventory.write', static function (UserContext $user, Authorization $auth, SystemSettingsRepository $repository) use ($request): Response {
            $settings = $repository->saveInventorySettings($request->input(), $user->id);
            return Response::json(['ok' => true, 'settings' => $settings, 'schema' => InventorySettingsSchema::sections()]);
        });
    }

    public static function themeDefaults(): array
    {
        $defaults = SystemSettingsRepository::defaults();
        return array_intersect_key($defaults, array_flip(['primary_color', 'accent_color', 'font_family', 'font_size', 'logo_size', 'timezone', 'number_format']));
    }

    private function run(string $permission, callable $action): Response
    {
        try {
            $pdo = Database::connection($this->config);
            $user = (new AuthService($pdo))->currentUser();
            if (!$user) throw new AuthenticationRequiredException('Sign in to use Settings.');
            $authorization = new Authorization($pdo, $user);
            if (!$authorization->allows($permission)) throw new AccessDeniedException('You do not have permission to perform this Settings action.');
            return $action($user, $authorization, new SystemSettingsRepository($pdo));
        } catch (AccessDeniedException $error) {
            return Response::json(['ok' => false, 'error' => $error->getMessage()], 403);
        } catch (AuthenticationRequiredException $error) {
            return Response::json(['ok' => false, 'error' => $error->getMessage()], 401);
        } catch (InvalidArgumentException $error) {
            return Response::json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (PDOException $error) {
            error_log('System Settings database operation failed: ' . $error->getMessage());
            return Response::json(['ok' => false, 'error' => 'System Settings could not be loaded or saved. Apply the latest database migrations and try again.'], 500);
        } catch (Throwable $error) {
            error_log('System Settings operation failed: ' . $error->getMessage());
            return Response::json(['ok' => false, 'error' => 'System Settings could not be loaded or saved.'], 500);
        }
    }
}
