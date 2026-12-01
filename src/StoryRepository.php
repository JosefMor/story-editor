<?php

declare(strict_types=1);

final class StoryRepository
{
    public static function directory(): string
    {
        $config = require __DIR__ . '/../config/app.php';
        return $config['stories_dir'];
    }

    public static function validateName(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/D', $name)) {
            throw new InvalidArgumentException('File Name may contain only letters, digits, underscores, and hyphens.');
        }
        return $name . '.html';
    }

    public static function load(string $name): string
    {
        $filename = self::validateName($name);
        $path = self::directory() . '/' . $filename;
        if (!is_file($path)) {
            throw new RuntimeException('Story file was not found.');
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Story file could not be read.');
        }
        return $content;
    }

    public static function save(string $name, string $html): void
    {
        $filename = self::validateName($name);
        $folder = self::directory();
        if (!is_dir($folder) && !mkdir($folder, 0777, true) && !is_dir($folder)) {
            throw new RuntimeException('Story repository could not be created.');
        }
        if (file_put_contents($folder . '/' . $filename, $html, LOCK_EX) === false) {
            throw new RuntimeException('Story file could not be saved.');
        }
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        $folder = self::directory();
        if (!is_dir($folder)) {
            return [];
        }
        $names = [];
        foreach (glob($folder . '/*.html') ?: [] as $file) {
            $name = basename($file, '.html');
            if (preg_match('/^[A-Za-z0-9_-]+$/D', $name)) {
                $names[] = $name;
            }
        }
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $names;
    }
}
