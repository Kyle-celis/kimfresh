<?php
// app/Controllers/SettingsController.php — strict MVC Controller
class SettingsController extends Controller
{
    public function index()
    {
        $this->requireAuth();

        require_once __DIR__ . '/../Models/Settings.php';
        $model = new Settings($this->conn);

        $admin_id = $_SESSION['admin_id'];
        $msg = '';
        $msg_type = '';

        // --- POST handlers ---
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['update_profile'])) {
                require_once __DIR__ . '/../../core/Input.php';
                $name = kimfresh_text($_POST['name'] ?? '', 150);
                $new_password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

                if ($name === '') {
                    $msg = 'Name is required.';
                    $msg_type = 'error';
                } elseif ($new_password !== '' && !kimfresh_valid_password($new_password)) {
                    $msg = 'Password must be 8-72 characters and include a letter and a number.';
                    $msg_type = 'error';
                } else {
                    $model->updateProfile($admin_id, $name, $new_password);
                    $_SESSION['admin_name'] = $name;
                    logActivity($this->conn, $admin_id, 'Updated admin settings');
                    $msg = 'Profile updated successfully!';
                    $msg_type = 'success';
                }
            }
            if (isset($_POST['update_schedule'])) {
                $open_time  = (string)($_POST['open_time'] ?? '');
                $close_time = (string)($_POST['close_time'] ?? '');
                $validTime = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';
                if (!preg_match($validTime, $open_time) || !preg_match($validTime, $close_time)) {
                    $msg = 'Please enter valid opening and closing times.';
                    $msg_type = 'error';
                } else {
                    $model->updateSchedule($open_time, $close_time);
                    logActivity($this->conn, $admin_id, "Updated Store Schedule to $open_time - $close_time");
                    $msg = 'Store schedule updated successfully!';
                    $msg_type = 'success';
                }
            }
        }

        // --- Fetch data ---
        $admin = $model->getAdmin($admin_id);
        $store = $model->getStore();

        $this->view('settings/index', [
            'admin'    => $admin,
            'store'    => $store,
            'msg'      => $msg,
            'msg_type' => $msg_type,
        ]);
    }
}