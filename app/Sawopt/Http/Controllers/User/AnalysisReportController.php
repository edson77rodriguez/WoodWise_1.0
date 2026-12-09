<?php

namespace App\Sawopt\Http\Controllers\User;

use Illuminate\Routing\Controller;
use App\Sawopt\Models\Analysis;
use App\Sawopt\Services\AnalysisReportDataBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class AnalysisReportController extends Controller
{
    public function __invoke(
        Analysis $analysis,
        AnalysisReportDataBuilder $reportDataBuilder
    ): Response {

        $pdf = Pdf::loadView(
            'sawopt.report',
            $reportDataBuilder->build($analysis)
        )
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
            ], true);

        $pdf->render();
        $pdf->getCanvas()->page_text(
            480,
            820,
            'Página {PAGE_NUM} de {PAGE_COUNT}',
            'DejaVu Sans',
            8,
            [0.035, 0.145, 0.102]
        );

        return $pdf->download('SAWOPT_AI_Analisis_'.$analysis->getKey().'.pdf');
    }
}
