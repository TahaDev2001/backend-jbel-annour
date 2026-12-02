<?php

namespace App\Http\Controllers;

use App\Models\Facture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Consultation en lecture seule des factures du fournisseur connecté,
 * limitée aux factures dont l'ICE correspond à celui de son compte.
 */
class FournisseurFactureController extends Controller
{
    // GET /api/factures?search=&depuis=&jusqu=&nature=&page=
    public function index(Request $request)
    {
        $stats = $this->mesFactures($request)
            ->selectRaw("COUNT(*) AS total_factures,
                COALESCE(SUM(montant_ttc),0) AS total_ttc,
                COALESCE(SUM(CASE WHEN doc_facture_pdf IS NOT NULL AND doc_facture_pdf <> '' THEN 1 ELSE 0 END),0) AS avec_docs")
            ->toBase()
            ->first();

        $page = $this->mesFactures($request)
            ->filtrer($request)
            ->orderByDesc('date_facture')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'total_pages' => max($page->lastPage(), 1),
                'per_page' => 20,
            ],
            'stats' => [
                'total_factures' => (int) $stats->total_factures,
                'total_ttc' => (float) $stats->total_ttc,
                'avec_docs' => (int) $stats->avec_docs,
            ],
            'natures' => Facture::NATURES,
            'ice' => $request->user()->ice,
        ]);
    }

    // GET /api/factures/{id}
    public function show(Request $request, int $id)
    {
        return response()->json($this->mesFactures($request)->findOrFail($id));
    }

    // GET /api/factures/download/{filename}
    public function download(Request $request, string $filename)
    {
        $filename = basename($filename);

        if (! preg_match('/^[A-Za-z0-9._-]+\.(pdf|png|jpe?g|webp)$/i', $filename)) {
            abort(404, 'Fichier introuvable.');
        }

        // Le fichier doit appartenir à une facture du fournisseur.
        $autorise = $this->mesFactures($request)
            ->where(function (Builder $q) use ($filename) {
                $q->where('doc_facture_pdf', $filename)
                    ->orWhere('doc_attestation_fisc', $filename)
                    ->orWhere('doc_rib', $filename)
                    ->orWhere('doc_bon_commande', 'like', '%'.addcslashes($filename, '%_\\').'%');
            })
            ->get()
            ->contains(fn (Facture $f) => in_array($filename, $f->fichiers(), true));

        if (! $autorise) {
            abort(404, 'Fichier introuvable.');
        }

        $path = config('services.factures_upload_dir').DIRECTORY_SEPARATOR.$filename;

        if (! is_file($path)) {
            Log::warning('Document de facture absent du dossier', ['path' => $path]);
            abort(404, 'Ce document est momentanément indisponible. Veuillez contacter JBEL ANNOUR.');
        }

        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function mesFactures(Request $request): Builder
    {
        return Facture::query()->pourIce($request->user()->ice);
    }
}
