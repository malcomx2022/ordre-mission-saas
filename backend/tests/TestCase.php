<?php

namespace Tests;

use App\Models\Organisation;
use App\Support\Organisations\Contexte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Organisation au nom de laquelle le test s'exécute (fixtures et assertions). */
    public ?Organisation $organisation = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            Contexte::definir(null);
            $this->organisation = Contexte::plateforme(fn () => Organisation::create([
                'code' => 'org-test',
                'nom' => 'Organisation de test',
                'sigle' => 'ORG',
            ])->refresh());
            Contexte::definir($this->organisation->id);
        }
    }

    /**
     * Un dossier storage/ par processus de test : les suites parallèles ne
     * partagent ni fichiers de paiement, ni paraphes, ni vues compilées ; et jamais
     * celui du développeur.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $jeton = getenv('TEST_TOKEN') ?: 'seul';

        $racine = sys_get_temp_dir()."/om-tests/{$jeton}";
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
