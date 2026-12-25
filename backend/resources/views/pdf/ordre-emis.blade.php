@php
    $langue = $modele['langue'] ?? 'fr';
    $t = fn (string $s, array $v = []) => \App\Support\Langue::dire($s, $langue, $v);
    $couleur = \App\Support\PdfAssets::couleur();
    $fcfa = fn (int $n) => \App\Support\Devise::montant($n, $indemnites['devise'] ?? 'XOF');
    $champs = fn (array $liste) => array_chunk(array_filter($liste, fn ($v) => filled($v)), 3, true);
@endphp
<!DOCTYPE html>
<html lang="{{ $langue }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $modele['titre'] }} {{ $reference }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1f2937; line-height: 1.45; }
        h1 { font-size: 18px; text-align: center; text-transform: uppercase; letter-spacing: 2px; margin: 14px 0 2px; color: {{ $couleur }}; }
        .ref { text-align: center; font-size: 12px; font-weight: bold; margin-bottom: 12px; }
        .avis { border: 1px solid #EBCF8A; background: #FBF3E0; color: #6B5010; padding: 7px 10px; margin-bottom: 12px; }
        h2 { font-size: 10.5px; text-transform: uppercase; letter-spacing: 1px; color: {{ $couleur }}; border-bottom: 1px solid #D5DBE1; padding-bottom: 3px; margin: 14px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        .grille td { width: 33%; vertical-align: top; padding: 3px 8px 3px 0; }
        .label { font-size: 8.5px; color: #6b7280; }
        .value { font-weight: bold; }
        .liste th { font-size: 8.5px; color: #6b7280; text-align: left; padding: 4px 6px; background: #F3F5F7; }
        .liste td { padding: 5px 6px; border-bottom: 1px solid #E5E7EB; vertical-align: top; }
        .visas td { width: 33%; vertical-align: top; padding: 8px; border: 1px solid #D5DBE1; }
        .petit { font-size: 8.5px; color: #4b5563; }
        .pied { margin-top: 14px; page-break-inside: avoid; }
    </style>
</head>
<body>
    @include('pdf.partials.entete')

    @if(! $qr)
        <div class="avis" style="text-align:center"><strong>{{ $t('APERÇU DU MODÈLE — données fictives, sans valeur') }}</strong></div>
    @endif

    <h1>{{ $modele['titre'] }}</h1>
    <div class="ref">{{ $t('N°') }} {{ $reference }}@if($version > 1) — {{ $t('version') }} {{ $version }}@endif</div>

    @if($motif)
        <div class="avis"><strong>{{ $t('Avenant.') }}</strong> {{ $t('Cette version remplace la précédente. Motif : :motif', ['motif' => $motif]) }}</div>
    @endif

    @foreach($modele['blocs'] as $bloc)
        @if($bloc === 'beneficiaire')
            <h2>{{ $t('Bénéficiaire') }}</h2>
            <table class="grille">
                @foreach($champs(['Nom et prénoms' => $beneficiaire['nom'], 'Matricule' => $beneficiaire['matricule'], 'Grade ou fonction' => $beneficiaire['grade'], 'Catégorie' => $beneficiaire['categorie'], 'Rôle dans la mission' => $t($beneficiaire['role'])]) as $rangee)
                    <tr>@foreach($rangee as $l => $v)<td><div class="label">{{ $t($l) }}</div><div class="value">{{ $v }}</div></td>@endforeach</tr>
                @endforeach
            </table>
        @elseif($bloc === 'mission')
            <h2>{{ $t('Mission') }}</h2>
            <div class="label">{{ $t('Objet') }}</div><div class="value">{{ $mission['objet'] }}</div>
            @if(filled($mission['contexte']))<div class="label" style="margin-top:4px">{{ $t('Contexte') }}</div><div>{!! nl2br(e($mission['contexte'])) !!}</div>@endif
            <table class="grille" style="margin-top:4px">
                @foreach($champs(['Destination' => $mission['destination'], 'Zone' => $mission['zone'], 'Départ' => $mission['du'], 'Retour' => $mission['au'], 'Durée' => $t(':n jour(s)', ['n' => $mission['nb_jours']]), 'Également en mission' => implode(', ', $mission['autres'])]) as $rangee)
                    <tr>@foreach($rangee as $l => $v)<td><div class="label">{{ $t($l) }}</div><div class="value">{{ $v }}</div></td>@endforeach</tr>
                @endforeach
            </table>
        @elseif($bloc === 'itineraire' && $etapes !== [])
            <h2>{{ $t('Itinéraire') }}</h2>
            <table class="liste">
                <tr><th style="width:22%">{{ $t('Dates') }}</th><th style="width:30%">{{ $t('Lieu') }}</th><th>{{ $t('Contact sur place') }}</th></tr>
                @foreach($etapes as $e)
                    <tr><td>{{ $e['au'] === $e['du'] ? $e['du'] : $t(':du au :au', ['du' => $e['du'], 'au' => $e['au']]) }}</td><td><strong>{{ $e['lieu'] }}</strong></td><td>{{ $e['contact'] ?: '—' }}</td></tr>
                @endforeach
            </table>
        @elseif($bloc === 'activites' && ($livrables !== [] || collect($etapes)->contains(fn ($e) => filled($e['activites']))))
            <h2>{{ $t('Activités et livrables attendus') }}</h2>
            @foreach($etapes as $e)
                @if(filled($e['activites']))<div style="margin-bottom:3px"><strong>{{ $e['lieu'] }} :</strong> {{ $e['activites'] }}</div>@endif
            @endforeach
            @foreach($livrables as $l)
                <div>{{ $t('Livrable :') }} <strong>{{ $l['intitule'] }}</strong>@if($l['echeance']){{ $t(', pour le :date', ['date' => $l['echeance']]) }}@endif</div>
            @endforeach
        @elseif($bloc === 'logistique')
            @php $rangees = $champs(['Moyen de transport' => $logistique['moyen_transport'], 'Véhicule' => $logistique['vehicule'], 'Projet' => $logistique['projet'], 'Bailleur' => $logistique['bailleur'], 'Centre de coûts' => $logistique['centre_cout'], 'Frais' => $logistique['tiers'] ? $t('Pris en charge par un organisme tiers') : null]); @endphp
            @if($rangees !== [])
                <h2>{{ $t('Transport et imputation') }}</h2>
                <table class="grille">
                    @foreach($rangees as $rangee)
                        <tr>@foreach($rangee as $l => $v)<td><div class="label">{{ $t($l) }}</div><div class="value">{{ $v }}</div></td>@endforeach</tr>
                    @endforeach
                </table>
            @endif
        @elseif($bloc === 'indemnites')
            <h2>{{ $t('Indemnités') }}</h2>
            @if($logistique['tiers'])
                <div>{{ $t('Aucune indemnité : frais pris en charge par un organisme tiers.') }}</div>
            @else
                <table class="grille">
                    <tr><td><div class="label">{{ $t('Prise en charge') }}</div><div class="value">{{ $indemnites['type'] }}, {{ $t(':n jour(s)', ['n' => $indemnites['nb_jours']]) }}</div></td><td><div class="label">{{ $t('Montant total (transport compris)') }}</div><div class="value">{{ $fcfa($indemnites['total']) }}</div></td></tr>
                </table>
            @endif
        @endif
    @endforeach

    @if(filled($modele['mentions']))
        <div style="margin-top:14px">{!! nl2br(e($modele['mentions'])) !!}</div>
    @endif

    <div class="pied">
        <h2>{{ $t('Autorisations') }}</h2>
        <table class="visas">
            @foreach(array_chunk($visas, 3) as $rangee)
                <tr>
                    @foreach($rangee as $v)
                        <td>
                            <div class="petit">{{ $v['libelle'] }}</div>
                            <div class="value">{{ $v['nom'] }}</div>
                            <div class="petit">{{ $v['fonction'] }}@if($v['pour']), {{ $t('par délégation de :nom', ['nom' => $v['pour']]) }}@endif</div>
                            <div class="petit">{{ $t('Approuvé le :le', ['le' => $v['le']]) }}</div>
                            <div class="petit">{{ $t('Contrôle :code', ['code' => $v['code']]) }}</div>
                        </td>
                    @endforeach
                    @for($i = count($rangee); $i < 3; $i++)<td style="border:none"></td>@endfor
                </tr>
            @endforeach
        </table>
        @if($qr)
            <table style="margin-top:12px">
                <tr>
                    <td style="width:96px"><img src="{{ $qr }}" style="width:86px;height:86px" alt=""></td>
                    <td style="vertical-align:middle" class="petit">
                        <strong>{{ $t('Vérifier ce document') }}</strong><br>
                        {{ $t('Scannez le code ou ouvrez :adresse', ['adresse' => $adresse]) }}<br>
                        {{ $t('Émis le :le.', ['le' => $emis_le]) }} {{ $t('Contrôle :code', ['code' => $controle]) }}. {{ $t('Ce document autorise le déplacement ; il n’ordonne aucun paiement.') }}
                    </td>
                </tr>
            </table>
        @endif
    </div>
</body>
</html>
