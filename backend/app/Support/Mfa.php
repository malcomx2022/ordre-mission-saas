<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Double authentification par application (TOTP, RFC 6238).
 *
 * L'obligation suit les PERMISSIONS et non le nom du profil : un rôle personnalisé ou
 * une permission accordée à un compte qui signe, paie ou administre y est donc soumis.
 */
final class Mfa
{
    /** Permissions qui engagent l'organisation ou donnent la main sur les comptes. */
    public const SENSIBLES = [
        Permissions::OM_VISER,
        Permissions::OM_APPROUVER,
        Permissions::PAIEMENTS_GENERER,
        Permissions::PAIEMENTS_CONFIRMER,
        Permissions::UTILISATEURS_GERER,
        Permissions::PARAMETRES_GERER,
        Permissions::ROLES_GERER,
    ];

    private const CODES_SECOURS = 8;

    /** Durée du défi entre le mot de passe et le code, en minutes. */
    private const DUREE_DEFI = 5;

    public static function exigeePour(User $user): bool
    {
        return (bool) config('plateforme.mfa_obligatoire')
            && ($user->estExploitant() || array_intersect(self::SENSIBLES, $user->permissions()) !== []);
    }

    /** Prépare un enrôlement : secret enregistré mais INACTIF tant qu'un code ne l'a pas confirmé. */
    public static function preparer(User $user): array
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $user->forceFill(['mfa_secret' => $secret, 'mfa_dernier_pas' => null])->saveQuietly();

        $url = (new Google2FA)->getQRCodeUrl(Parametres::nomApplication(), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($url);

        return ['secret' => $secret, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg)];
    }

    /**
     * Confirme l'enrôlement ; renvoie les codes de secours en clair, montrés une seule fois.
     *
     * @return string[]|null null si le code est faux
     */
    public static function activer(User $user, string $code): ?array
    {
        if ($user->mfa_secret === null || ! self::verifierTotp($user, $code)) {
            return null;
        }

        $codes = collect(range(1, self::CODES_SECOURS))->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill([
            'mfa_active_le' => now(),
            'mfa_codes' => array_map(fn (string $c) => Hash::make($c), $codes),
        ])->saveQuietly();

        return $codes;
    }

    public static function retirer(User $user): void
    {
        $user->forceFill(['mfa_secret' => null, 'mfa_codes' => null, 'mfa_active_le' => null, 'mfa_dernier_pas' => null])->saveQuietly();
    }

    /** Code de l'application, ou code de secours (alors consommé). */
    public static function verifier(User $user, string $code): bool
    {
        return self::verifierTotp($user, $code) || self::consommerSecours($user, $code);
    }

    /** Un code TOTP ne sert qu'une fois : l'intervalle utilisé est retenu, sous verrou. */
    private static function verifierTotp(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        return DB::transaction(function () use ($user, $code) {
            $verrou = User::whereKey($user->id)->lockForUpdate()->first();
            if ($verrou?->mfa_secret === null) {
                return false;
            }

            $pas = (new Google2FA)->verifyKeyNewer($verrou->mfa_secret, $code, (int) $verrou->mfa_dernier_pas, 1);
            if ($pas === false) {
                return false;
            }

            $verrou->forceFill(['mfa_dernier_pas' => $pas])->saveQuietly();

            return true;
        });
    }

    private static function consommerSecours(User $user, string $code): bool
    {
        $code = Str::upper(trim($code));
        if (preg_match('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $code) !== 1) {
            return false;
        }

        return DB::transaction(function () use ($user, $code) {
            $verrou = User::whereKey($user->id)->lockForUpdate()->first();

            foreach ((array) $verrou?->mfa_codes as $i => $hash) {
                if (Hash::check($code, $hash)) {
                    $verrou->forceFill(['mfa_codes' => array_values(array_diff_key($verrou->mfa_codes, [$i => 1]))])->saveQuietly();

                    return true;
                }
            }

            return false;
        });
    }

    /** Preuve chiffrée que le mot de passe a été vérifié ; n'ouvre aucune session. */
    public static function defi(User $user): string
    {
        return Crypt::encryptString(json_encode([
            'usage' => 'mfa',
            'user' => $user->id,
            // Un changement de mot de passe entre-temps annule le défi.
            'empreinte' => hash('sha256', $user->password),
            'exp' => now()->addMinutes(self::DUREE_DEFI)->timestamp,
        ]));
    }

    /** Compte visé par un défi encore valable (à lire en mode plateforme). */
    public static function compteDuDefi(string $defi): ?User
    {
        try {
            $charge = json_decode(Crypt::decryptString($defi), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (($charge['usage'] ?? null) !== 'mfa' || (int) ($charge['exp'] ?? 0) < now()->timestamp) {
            return null;
        }

        $user = User::find((int) $charge['user']);

        return $user && hash_equals((string) $charge['empreinte'], hash('sha256', $user->password)) ? $user : null;
    }
}
