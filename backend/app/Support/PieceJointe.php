<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pièce unique jointe à une ligne : contenu contrôlé, rangement privé, disque et base toujours d'accord. */
final class PieceJointe
{
    /**
     * @param  Closure(array<string,mixed>):array{0:mixed,1:?string}  $ecrire  reçoit les colonnes de la pièce ; rend [ligne, chemin remplacé]
     */
    public static function ranger(UploadedFile $fichier, string $dossier, Closure $ecrire): mixed
    {
        [$mime, $extension] = FichierControle::verifier($fichier, 'fichier');
        $chemin = $dossier.'/'.Str::uuid().'.'.$extension;
        $disque = Storage::disk('local');
        $disque->put($chemin, file_get_contents($fichier->getRealPath()));

        try {
            [$ligne, $ancien] = DB::transaction(fn () => $ecrire([
                'chemin' => $chemin, 'mime' => $mime, 'taille' => (int) $fichier->getSize(),
                'nom_original' => Str::limit(FichierControle::nomPropre($fichier->getClientOriginalName(), 'piece'), 250, ''),
                'empreinte' => hash_file('sha256', $fichier->getRealPath()),
            ]));
        } catch (\Throwable $e) {
            $disque->delete($chemin);
            throw $e;
        }
        if ($ancien !== null) {
            $disque->delete($ancien);
        }

        return $ligne;
    }

    public static function telecharger(object $ligne)
    {
        abort_unless($ligne->chemin !== null && Storage::disk('local')->exists($ligne->chemin), 404);

        return Storage::disk('local')->download($ligne->chemin, $ligne->nom_original, ['Content-Type' => $ligne->mime, 'X-Content-Type-Options' => 'nosniff']);
    }
}
