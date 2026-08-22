<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

use RuntimeException;

/**
 * Plain PHP templates. Data is extracted into the template's scope; every
 * template escapes with e() at the point of output.
 */
final class View
{
    public function __construct(private readonly string $basePath)
    {
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $file = $this->basePath . '/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($file)) {
            throw new RuntimeException("View not found: {$template}");
        }

        extract($data, EXTR_SKIP);

        // Every template can render partials via $view->render(...).
        $view = $this;

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $data */
    public function display(string $template, array $data = []): void
    {
        echo $this->render($template, $data);
    }
}
