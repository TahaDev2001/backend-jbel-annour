<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Facture extends Model
{
    protected $connection = 'facturation';

    protected $table = 'apm_depot_facture';

    public $timestamps = false;

    protected $fillable = [
        'numero_facture',
        'date_facture',
        'ice_fournisseur',
        'numero_bc',
        'numero_bl',
        'date_bl',
        'objet_facture',
        'type_facture',
        'type_document',
        'montant_ht',
        'montant_tva',
        'montant_ttc',
        'devise',
        'conditions_paiement',
        'date_echeance',
        'nature_operation',
        'nature_autres_detail',
        'doc_facture_pdf',
        'doc_bon_commande',
        'doc_attestation_fisc',
        'doc_rib',
        'notes',
        'declaration_acceptee',
    ];

    protected $appends = ['bc_files'];

    protected $casts = [
        'montant_ht' => 'float',
        'montant_tva' => 'float',
        'montant_ttc' => 'float',
        'declaration_acceptee' => 'boolean',
    ];

    public const NATURES = [
        'matieres_premieres' => 'Matières premières',
        'pieces_rechange' => 'Pièces de rechange',
        'services_industriels' => 'Services industriels',
        'transport' => 'Transport',
        'location' => 'Location',
        'travaux' => 'Travaux',
        'autres' => 'Autres',
    ];

    /**
     * Factures d'un fournisseur, identifié par son ICE (espaces ignorés).
     */
    public function scopePourIce(Builder $query, ?string $ice): Builder
    {
        $ice = preg_replace('/\s+/', '', (string) $ice);

        if ($ice === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereRaw("REPLACE(ice_fournisseur, ' ', '') = ?", [$ice]);
    }

    /**
     * Filtres de la liste : ?search=&depuis=&jusqu=&nature=
     */
    public function scopeFiltrer(Builder $query, Request $request): Builder
    {
        $search = trim((string) $request->query('search', ''));
        $depuis = trim((string) $request->query('depuis', ''));
        $jusqu = trim((string) $request->query('jusqu', ''));
        $nature = trim((string) $request->query('nature', ''));

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('numero_facture', 'like', "%{$search}%")
                    ->orWhere('numero_bc', 'like', "%{$search}%")
                    ->orWhere('objet_facture', 'like', "%{$search}%");
            });
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $depuis)) {
            $query->where('date_facture', '>=', $depuis);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $jusqu)) {
            $query->where('date_facture', '<=', $jusqu);
        }

        if ($nature !== '') {
            $query->where('nature_operation', $nature);
        }

        return $query;
    }

    /**
     * Noms de tous les fichiers rattachés à cette facture.
     */
    public function fichiers(): array
    {
        return array_values(array_filter(array_merge(
            [$this->doc_facture_pdf, $this->doc_attestation_fisc, $this->doc_rib],
            $this->bc_files
        )));
    }

    public function getBcFilesAttribute(): array
    {
        return self::parseDocList($this->attributes['doc_bon_commande'] ?? null);
    }

    public static function parseDocList(?string $raw): array
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return [];
        }

        if ($raw[0] === '[') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return array_values(array_filter($decoded, fn ($v) => $v !== null && $v !== ''));
            }
        }

        return [$raw];
    }
}