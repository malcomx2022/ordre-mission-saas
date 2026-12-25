<?php

namespace Tests;

use App\Models\Organisation;
use App\Services\OrganisationService;
use App\Services\ReferentielService;
use App\Support\Organisations\Contexte;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Organisation au nom de laquelle le test s'exécute (fixtures et assertions). */
    public ?Organisation $organisation = null;

    protected function setUp(): void
    {
        // Une base recréée réutilise les mêmes numéros d'organisation : pas de fichier d'un test précédent.
        (new Filesystem)->deleteDirectory(self::racine().'/app');
        parent::setUp();
        // Le contexte est statique : un test ne doit pas hériter de l'organisation du précédent.
        Contexte::definir(null);

        if (array_intersect([RefreshDatabase::class, DatabaseTruncation::class], class_uses_recursive($this))) {
            $this->organisation = Contexte::plateforme(fn () => Organisation::create([
                'code' => 'org-test',
                'nom' => 'Organisation de test',
                'sigle' => 'ORG',
            ])->refresh());
            Contexte::definir($this->organisation->id);
            self::equiper();
        }
    }

    /** Référentiels, circuit et modèle d'ordre de départ, comme toute organisation créée par la plateforme. */
    public static function equiper(string $modele = 'ADMINISTRATION_BJ'): void
    {
        app(ReferentielService::class)->installer($modele);
        app(OrganisationService::class)->equiper($modele);
    }

    private static function racine(): string
    {
        return sys_get_temp_dir().'/om-tests/'.(getenv('TEST_TOKEN') ?: 'seul');
    }

    /**
     * Un dossier storage/ par processus de test : les suites parallèles ne
     * partagent ni fichiers de paiement, ni paraphes, ni vues compilées ; et jamais
     * celui du développeur.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $racine = self::racine();
        foreach (['app/private', 'app/backups', 'framework/cache/data', 'framework/views', 'framework/sessions', 'logs', 'fonts'] as $d) {
            @mkdir("{$racine}/{$d}", 0775, true);
        }
        $app->useStoragePath($racine);
        config([
            'filesystems.racine_privee' => "{$racine}/app/private",
            'filesystems.disks.local.root' => "{$racine}/app/private/sans-organisation",
            'filesystems.disks.public.root' => "{$racine}/app/public",
            'view.compiled' => "{$racine}/framework/views",
            'dompdf.options.font_dir' => "{$racine}/fonts",
            'dompdf.options.font_cache' => "{$racine}/fonts",
        ]);

        return $app;
    }
}
