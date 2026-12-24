<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Item;
use App\Services\Features;
use App\Services\Pdf\PdfText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The switches on the Features tab.
 *
 * @since 0.23.0
 */
class FeatureController extends Controller
{
    /**
     * Save the switches that were submitted and have changed.
     *
     * @since 0.23.0
     */
    public function update(Request $request, Features $features, PdfText $text): RedirectResponse
    {
        $data = $request->validate(['features' => ['required', 'array'], 'features.*' => ['boolean']]);

        foreach ($features->offered() as $feature) {
            $on = $data['features'][$feature->value] ?? null;

            if ($on !== null && (bool) $on !== $features->enabled($feature)) {
                $features->set($feature, (bool) $on);

                if ($feature === Feature::Pdfs && $on) {
                    $this->readWaitingPdfs($text);
                }
            }
        }

        return redirect()->route('settings.show', 'features')->with('status', 'Features saved.');
    }

    /**
     * Queue the PDFs whose job was skipped while the feature was off.
     *
     * @since 0.23.0
     */
    private function readWaitingPdfs(PdfText $text): void
    {
        Item::query()->select(['id', 'pdf_bytes', 'pdf_hash', 'pdf_text_hash'])->where('pdf_bytes', '>', 0)->whereRaw('pdf_hash is not pdf_text_hash')
            ->lazyById()->each($text->dispatch(...));
    }
}
