<?php
// core/Controller.php — strict, framework-free

class Controller
{
    protected $conn;

    public function __construct($conn)
    {
        $this->conn = $conn;
        $this->verifyCsrf();
    }

    // Render a view from app/Views/
    protected function view($path, $data = [])
    {
        extract($data, EXTR_SKIP);
        $file = __DIR__ . '/../app/Views/' . $path . '.php';
        if (!file_exists($file)) {
            error_log('[KimFresh] Missing view: ' . $file);
            http_response_code(500);
            die('Service temporarily unavailable.');
        }
        require $file;
    }

    // Redirect
    protected function redirect($path)
    {
        header("Location: {$path}");
        exit();
    }

    // Guard: require a valid, active admin session.
    protected function requireAuth()
    {
        require_once __DIR__ . '/Auth.php';
        kimfresh_require_admin($this->conn);
    }

    // Guard: verify CSRF on every state-changing request
    protected function verifyCsrf(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        require_once __DIR__ . '/Csrf.php';
        $token = $_POST['_csrf'] ?? '';
        if (!Csrf::verify($token)) {
            http_response_code(419);
            die('CSRF token missing or invalid. Go back, refresh the page, and try again.');
        }
    }

    // JSON response (for API endpoints)
    protected function json($data, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit();
    }
    // ============================================================
    // PATCH-3: Flash Messages (One-time session alerts)
    // ============================================================
    protected function flash(string $type, string $message): void
    {
        $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
    }

    public static function getFlash(): ?array
    {
        if (empty($_SESSION['_flash'])) return null;
        $f = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return $f;
    }
}

function flash_get(): ?array
{
    return Controller::getFlash();
}