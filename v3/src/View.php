<?php
declare(strict_types=1);
namespace PIZ\V3;

final class View
{
    public static function render(string $view, array $data = [], string $layout = 'layout'): void
    {
        $viewFile = V3_ROOT . '/src/Views/' . $view . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            exit('View not found: ' . h($view));
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();
        if ($layout === 'none') {
            echo $content;
            return;
        }
        $layoutFile = V3_ROOT . '/src/Views/' . $layout . '.php';
        require $layoutFile;
    }
}
