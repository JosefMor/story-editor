<?php

declare(strict_types=1);

final class ApiResponse
{
    public static function run(callable $handler): void
    {
        ob_start();
        set_error_handler(
            static function (int $severity, string $message, string $file, int $line): never {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
        );

        try {
            $handler();
            $output = (string) ob_get_clean();
            restore_error_handler();
            echo $output;
        } catch (Throwable $exception) {
            ob_end_clean();
            restore_error_handler();
            error_log(sprintf(
                'Story editor API failure: %s in %s:%d',
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            ));
            self::send(500, ['error' => 'The server could not complete this request.']);
        }
    }

    public static function send(int $status, array $body): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
