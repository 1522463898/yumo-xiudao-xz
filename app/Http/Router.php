<?php

declare(strict_types=1);

namespace Daoyou\Http;

use Daoyou\Core\ApiException;

/** 极简路由：支持 {param} 路径参数。 */
final class Router
{
    /** @var array<string, array<int, array{pattern: string, handler: callable|array}>> */
    private array $routes = [];

    /** @var array<string, string> */
    private array $params = [];

    public function get(string $pattern, callable|array $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable|array $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable|array $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function delete(string $pattern, callable|array $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    private function add(string $method, string $pattern, callable|array $handler): void
    {
        $regex = preg_replace_callback('/\{([a-zA-Z_]+)\}/', static function (array $m): string {
            return '(?P<' . $m[1] . '>[^/]+)';
        }, $pattern);
        $this->routes[$method][] = ['pattern' => '#^' . $regex . '$#', 'handler' => $handler];
    }

    /** @return array<string, mixed> */
    public function params(): array
    {
        return $this->params;
    }

    /** @return mixed 控制器返回值（通常为数组） */
    public function dispatch(string $method, string $path): mixed
    {
        $allowed = [];
        foreach ($this->routes as $verb => $routes) {
            if ($verb !== $method) {
                continue;
            }
            foreach ($routes as $route) {
                if (preg_match($route['pattern'], $path, $m) !== 1) {
                    continue;
                }
                $this->params = [];
                foreach ($m as $key => $value) {
                    if (is_string($key)) {
                        $this->params[$key] = rawurldecode($value);
                    }
                }
                $handler = $route['handler'];
                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    $instance = new $class();
                    return $instance->{$action}(...$this->buildArgs($class, $action));
                }
                return $handler(...$this->buildArgsForClosure($handler));
            }
        }

        foreach ($this->routes as $verb => $routes) {
            foreach ($routes as $route) {
                if (preg_match($route['pattern'], $path) === 1) {
                    $allowed[] = $verb;
                }
            }
        }

        if ($allowed !== []) {
            throw new ApiException('该资源不支持 ' . $method . ' 方法', 405);
        }
        throw new ApiException('接口不存在', 404);
    }

    /** @param class-string $class */
    private function buildArgs(string $class, string $action): array
    {
        $args = [];
        try {
            $method = new \ReflectionMethod($class, $action);
            foreach ($method->getParameters() as $param) {
                $type = $param->getType();
                if ($type instanceof \ReflectionNamedType && $type->getName() === Request::class) {
                    $args[] = new Request();
                } else {
                    $args[] = $this->params[$param->getName()] ?? null;
                }
            }
        } catch (\ReflectionException) {
            $args[] = new Request();
        }
        return $args;
    }

    private function buildArgsForClosure(callable $handler): array
    {
        $args = [];
        try {
            $function = new \ReflectionFunction($handler);
            foreach ($function->getParameters() as $param) {
                $type = $param->getType();
                if ($type instanceof \ReflectionNamedType && $type->getName() === Request::class) {
                    $args[] = new Request();
                } else {
                    $args[] = $this->params[$param->getName()] ?? null;
                }
            }
        } catch (\ReflectionException) {
            // 忽略
        }
        return $args;
    }
}
