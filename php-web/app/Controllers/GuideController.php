<?php
// app/Controllers/GuideController.php — short in-app guide for dispatch rules.
class GuideController extends Controller
{
    public function index()
    {
        $this->requireAuth();

        $this->view('guide/index');
    }
}
