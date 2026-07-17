<?php

declare(strict_types=1);

namespace nova\plugin\installer;

use function nova\framework\config;

use nova\framework\core\StaticRegister;
use nova\framework\event\EventManager;
use nova\framework\exception\AppExitException;
use nova\framework\http\Response;
use nova\framework\route\RouteTrait;

/**
 * 安装向导管理器
 *
 * 未安装时拦截业务路由并跳转到 /installer；
 * 已安装时禁止再访问安装页。
 */
class InstallerManager extends StaticRegister
{
    use RouteTrait;

    public function __construct()
    {
        $this->controllerNamespace = 'nova\\plugin\\installer\\controller\\';
        $this->registerRoutes();
    }

    private function registerRoutes(): void
    {
        if (self::isInstalled()) {
            return;
        }

        $this->get('/installer', $this->map('index', 'index'));
        $this->get('/installer/index', $this->map('index', 'index'));
        $this->post('/installer/save', $this->map('index', 'save'));
    }

    public static function registerInfo(): void
    {
        if (self::isInstalled()) {
            return;
        }
        self::getInstance()->bindPrefixDispatch('/installer');

        // 优先级 0：早于 LoginManager 等其它 route.before 监听器
        EventManager::addListener('route.before', static function ($event, &$uri) {
            if (str_starts_with($uri, '/installer') || self::isStaticAsset($uri)) {
                return;
            }
            throw new AppExitException(Response::asRedirect('/installer'), 'Not installed');
        }, 0);
    }

    private static function isStaticAsset(string $uri): bool
    {
        return str_starts_with($uri, '/static')
            || str_starts_with($uri, '/favicon')
            || (bool)preg_match('#^/[a-z0-9_]+/static/#i', $uri);
    }

    public static function isInstalled(): bool
    {
        return (bool)config('installed');
    }
}
