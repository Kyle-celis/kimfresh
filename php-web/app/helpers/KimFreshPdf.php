<?php
// app/helpers/KimFreshPdf.php — FPDF subclass for KimFresh reports

class KimFreshPdf extends FPDF
{
    public $title = 'KimFresh Document';
    public $subtitle = '';

    public function Header()
    {
        // Title
        $this->SetFont('Arial', 'B', 16);
        $this->SetTextColor(33, 33, 33);
        $this->Cell(0, 9, $this->title, 0, 1, 'C');

        if ($this->subtitle !== '') {
            $this->SetFont('Arial', '', 11);
            $this->SetTextColor(100, 100, 100);
            $this->Cell(0, 6, $this->subtitle, 0, 1, 'C');
        }

        // Date line
        $this->SetFont('Arial', 'I', 9);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 5, 'Generated on ' . date('F j, Y \a\t g:i A'), 0, 1, 'C');

        // Divider
        $this->SetDrawColor(195, 66, 0);
        $this->SetLineWidth(0.6);
        $this->Line(10, $this->GetY() + 2, 200, $this->GetY() + 2);
        $this->Ln(6);
    }

    public function Footer()
    {
        $this->SetY(-14);
        $this->SetDrawColor(200, 200, 200);
        $this->SetLineWidth(0.3);
        $this->Line(10, $this->GetY(), 200, $this->GetY());
        $this->Ln(2);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(128, 128, 128);
        $this->Cell(0, 8, 'KimFresh IoT System  |  Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'C');
    }
}
