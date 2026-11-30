<?php
// app/Controllers/LogoutController.php — strict MVC Controller
class LogoutController extends Controller
{
    public function index()
    {
        if (isset($_SESSION['admin_id'])) {
            logActivity($this->conn, $_SESSION['admin_id'], "Admin logged out");
        }

        require_once __DIR__ . '/../../core/Auth.php';
        kimfresh_destroy_session();
        $this->redirect('/php-web/public/login');
    }
}
