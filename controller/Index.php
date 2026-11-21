<?php

declare(strict_types=1);

namespace nova\plugin\installer\controller;

use function nova\framework\config;

use nova\framework\core\Logger;
use nova\framework\http\Response;
use nova\framework\route\Controller;
use nova\plugin\installer\InstallerManager;
use nova\plugin\login\db\Dao\UserDao;
use nova\plugin\tpl\ViewResponse;
use Throwable;

class Index extends Controller
{
    public function index(): Response
    {
        if (InstallerManager::isInstalled()) {
            return Response::asRedirect('/');
        }

        $installer = $this->loadInstallerConfig();
        $this->applyFieldDefaults($installer);
        $env = $this->checkEnvironment($installer);

        $title = config('login.systemName') ?? '系统';
        $data = [
            'title' => $title,
            'config' => $installer,
            'env' => $env,
            'env_ok' => $env['ok'],
        ];

        $view = new ViewResponse();
        $view->init(
            '',
            $data,
            '{',
            '}',
            ROOT_PATH . DS . 'nova' . DS . 'plugin' . DS . 'installer' . DS . 'tpl' . DS
        );
        return $view->asTpl('index', $data);
    }

    public function save(): Response
    {
        if (InstallerManager::isInstalled()) {
            return Response::asJson(['code' => 500, 'msg' => '已安装']);
        }

        $installer = $this->loadInstallerConfig();
        $env = $this->checkEnvironment($installer);
        if (!$env['ok']) {
            $failed = [];
            foreach ($env['items'] as $item) {
                if ($item['required'] && !$item['pass']) {
                    $failed[] = $item['name'] . '：' . $item['detail'];
                }
            }
            return Response::asJson([
                'code' => 400,
                'msg' => '环境检查未通过：' . implode('；', $failed),
            ]);
        }

        $post = $this->request->post() ?: [];
        $needAdmin = !empty($installer['require_admin']);

        try {
            foreach ($installer['steps'] ?? [] as $step) {
                if (!is_array($step)) {
                    continue;
                }
                if (($step['action'] ?? '') === 'read_admin') {
                    $needAdmin = true;
                }
                foreach ($step['fields'] ?? [] as $path => $field) {
                    if (!is_string($path) || $path === '' || !is_array($field)) {
                        continue;
                    }
                    $value = !empty($field['disabled'])
                        ? ($field['default'] ?? config($path))
                        : $this->postValue($post, $path);
                    if ($value === null && !empty($field['required'])) {
                        return Response::asJson([
                            'code' => 400,
                            'msg' => ($field['title'] ?? $path) . ' 不能为空',
                        ]);
                    }
                    if ($value !== null) {
                        config($path, $value);
                    }
                }
            }

            $adminPassword = null;
            if ($needAdmin) {
                UserDao::getInstance()->initTable();
                $adminPassword = $this->readAdminPassword();
            }

            config('installed', true);
        } catch (Throwable $e) {
            Logger::error('安装失败：' . $e->getMessage(), $e->getTrace());
            return Response::asJson(['code' => 500, 'msg' => '安装失败：' . $e->getMessage()]);
        }

        $data = ['redirect' => '/login'];
        if ($needAdmin) {
            $data['username'] = 'admin';
            $data['password'] = $adminPassword;
        }

        return Response::asJson(['code' => 200, 'msg' => '安装完成', 'data' => $data]);
    }

    /**
     * @return array{ok: bool, items: list<array{name: string, required: bool, pass: bool, detail: string}>}
     */
    private function checkEnvironment(array $installer): array
    {
        $env = is_array($installer['env'] ?? null) ? $installer['env'] : [];
        $minPhp = (string)($env['php'] ?? '8.3.0');
        $extensions = $env['extensions'] ?? ['curl', 'gd', 'mbstring', 'pcntl', 'pdo'];
        $optional = $env['optional_extensions'] ?? ['redis'];
        $pdoDrivers = $env['pdo_drivers'] ?? ['sqlite', 'mysql'];
        $writable = $env['writable'] ?? ['runtime'];

        if (!is_array($extensions)) {
            $extensions = [];
        }
        if (!is_array($optional)) {
            $optional = [];
        }
        if (!is_array($pdoDrivers)) {
            $pdoDrivers = [];
        }
        if (!is_array($writable)) {
            $writable = [];
        }

        $items = [];

        $phpOk = version_compare(PHP_VERSION, $minPhp, '>=');
        $items[] = [
            'name' => 'PHP 版本',
            'required' => true,
            'pass' => $phpOk,
            'detail' => $phpOk
                ? PHP_VERSION
                : '当前 ' . PHP_VERSION . '，需要 >= ' . $minPhp,
        ];

        foreach ($extensions as $ext) {
            if (!is_string($ext) || $ext === '') {
                continue;
            }
            $loaded = extension_loaded($ext);
            $items[] = [
                'name' => '扩展 ' . $ext,
                'required' => true,
                'pass' => $loaded,
                'detail' => $loaded ? '已加载' : '未安装',
            ];
        }

        foreach ($optional as $ext) {
            if (!is_string($ext) || $ext === '') {
                continue;
            }
            $loaded = extension_loaded($ext);
            $items[] = [
                'name' => '扩展 ' . $ext,
                'required' => false,
                'pass' => $loaded,
                'detail' => $loaded ? '已加载' : '未安装（可选）',
            ];
        }

        $driverOk = false;
        $driverDetail = [];
        foreach ($pdoDrivers as $driver) {
            if (!is_string($driver) || $driver === '') {
                continue;
            }
            $loaded = extension_loaded('pdo_' . $driver);
            $driverDetail[] = $driver . ($loaded ? '✓' : '✗');
            if ($loaded) {
                $driverOk = true;
            }
        }
        if ($pdoDrivers !== []) {
            $items[] = [
                'name' => 'PDO 驱动',
                'required' => true,
                'pass' => $driverOk,
                'detail' => $driverOk
                    ? implode(' / ', $driverDetail)
                    : '需要至少一种：' . implode(', ', array_map('strval', $pdoDrivers)),
            ];
        }

        $configFile = ROOT_PATH . DS . 'config.php';
        // is_writable(不存在的文件) 恒为 false，必须区分「文件已存在」和「目录可创建」
        $configWritable = is_file($configFile)
            ? is_writable($configFile)
            : is_writable(ROOT_PATH);
        $items[] = [
            'name' => '配置文件可写',
            'required' => true,
            'pass' => $configWritable,
            'detail' => $configWritable
                ? (is_file($configFile) ? 'config.php' : '可创建 config.php')
                : '无法写入 ' . $configFile,
        ];

        // 双源节点目录：首次写 LoginConfig 等会 mkdir；目录已存在但不可写时要提前失败
        $nodesDir = defined('CONFIG_PATH') ? CONFIG_PATH : (ROOT_PATH . DS . 'config');
        $nodesOk = $this->ensureWritableDir($nodesDir);
        $items[] = [
            'name' => '配置目录可写',
            'required' => true,
            'pass' => $nodesOk,
            'detail' => $nodesOk ? $nodesDir : '无法创建/写入 ' . $nodesDir,
        ];

        foreach ($writable as $rel) {
            if (!is_string($rel) || $rel === '') {
                continue;
            }
            $path = ROOT_PATH . DS . str_replace(['/', '\\'], DS, $rel);
            $pass = $this->ensureWritableDir($path);
            $items[] = [
                'name' => '目录可写 ' . $rel,
                'required' => true,
                'pass' => $pass,
                'detail' => $pass ? $path : '不可写：' . $path,
            ];
        }

        $ok = true;
        foreach ($items as $item) {
            if ($item['required'] && !$item['pass']) {
                $ok = false;
                break;
            }
        }

        return ['ok' => $ok, 'items' => $items];
    }

    private function ensureWritableDir(string $path): bool
    {
        if (!is_dir($path)) {
            if (!@mkdir($path, 0755, true) && !is_dir($path)) {
                return false;
            }
        }
        return is_writable($path);
    }

    private function loadInstallerConfig(): array
    {
        $file = ROOT_PATH . DS . 'installer.php';
        if (!is_file($file)) {
            return [];
        }
        $config = require $file;
        return is_array($config) ? $config : [];
    }

    private function applyFieldDefaults(array &$installer): void
    {
        $installer['agreement'] = (string)($installer['agreement'] ?? '');
        if (!isset($installer['steps']) || !is_array($installer['steps'])) {
            $installer['steps'] = [];
            return;
        }

        foreach ($installer['steps'] as &$step) {
            if (!is_array($step)) {
                $step = [];
            }
            $step['action'] = (string)($step['action'] ?? '');
            if (!isset($step['fields']) || !is_array($step['fields'])) {
                $step['fields'] = [];
                continue;
            }

            foreach ($step['fields'] as $path => &$field) {
                if (!is_array($field)) {
                    $field = [];
                }
                $field = array_merge([
                    'title' => is_string($path) ? $path : '',
                    'type' => 'input',
                    'default' => '',
                    'required' => false,
                    'disabled' => false,
                    'desc' => '',
                    'options' => [],
                ], $field);

                if (!is_array($field['options'])) {
                    $field['options'] = [];
                }

                // PHP 会把表单名里的点变成下划线，改用 a[b] 形式
                $field['name'] = is_string($path) ? $this->pathToFormName($path) : '';
            }
            unset($field);
        }
        unset($step);
    }

    private function pathToFormName(string $path): string
    {
        $parts = explode('.', $path);
        $name = array_shift($parts);
        foreach ($parts as $part) {
            $name .= '[' . $part . ']';
        }
        return $name;
    }

    private function postValue(array $post, string $path): mixed
    {
        $parts = explode('.', $path);
        $value = $post;
        foreach ($parts as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }
        if (is_string($value)) {
            $value = trim($value);
            return $value === '' ? null : $value;
        }
        return $value;
    }

    private function readAdminPassword(): ?string
    {
        $file = ROOT_PATH . DS . 'runtime' . DS . 'admin_password.txt';
        if (!is_file($file)) {
            return null;
        }
        $content = trim((string)file_get_contents($file));
        if ($content === '') {
            return null;
        }
        if (preg_match('/密码[:：]\s*(\w+)/u', $content, $m)) {
            return $m[1];
        }
        return null;
    }
}
