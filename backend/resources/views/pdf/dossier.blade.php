@php
    $f = fn (?int $n) => $n === null ? '—' : number_format($n, 0, ',', ' ');
    $d = fn (?string $s) => $s ? \Carbon\Carbon::parse($s)->timezone(config('app.timezone'))->format('d/m/Y') : '—';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><title>Dossier de mission</title>@include('pdf.partials.style-terrain')</head>
<body>
@include('pdf.partials.entete')
<h1>Dossier de mission</h1>
<table class="champs">
    <tr><td class="label">Objet</td><td><strong>{{ $mission['objet'] }}</strong></td></tr>
    <tr><td class="label">Destination et dates</td><td>{{ $mission['destination'] }}, du {{ $d($mission['date_depart']) }} au {{ $d($mission['date_retour']) }}</td></tr>
    <tr><td class="label">État du dossier</td><td><strong>{{ $cloture ? 'Clos le '.$d($cloture['le']).' par '.$cloture['par'] : 'En cours' }}</strong></td></tr>
</table>
<h2>Prévu et réalisé ({{ $symbole }})</h2>
<table>
    <tr><th></th><th class="d">Prévu</th><th class="d">Réalisé</th></tr>
    <tr><td>Durée (jours)</td><td class="d">{{ $f($synthese['jours_prevus']) }}</td><td class="d">{{ $f($synthese['jours_realises']) }}</td></tr>
    <tr><td>Indemnités</td><td class="d">{{ $f($synthese['budget_prevu'] - $synthese['dont_frais_prevus']) }}</td><td class="d">{{ $f($synthese['indemnites']) }}</td></tr>
    <tr><td>Frais réels</td><td class="d">{{ $f($synthese['dont_frais_prevus']) }}</td><td class="d">{{ $f($synthese['frais']) }}</td></tr>
    <tr><td><strong>Total</strong></td><td class="d"><strong>{{ $f($synthese['budget_prevu']) }}</strong></td><td class="d"><strong>{{ $f($synthese['indemnites'] + $synthese['frais']) }}</strong></td></tr>
    <tr><td>Réglé</td><td></td><td class="d">{{ $f($synthese['regle']) }}</td></tr>
    @if($synthese['recouvre'])<tr><td>Recouvré</td><td></td><td class="d">{{ $f($synthese['recouvre']) }}</td></tr>@endif
</table>
<h2>Autorisations</h2>
@foreach($autorisations as $a)<p>{{ $a['type'] === 'AVENANT' ? 'Avenant' : 'Demande' }} {{ $a['numero'] }} : @foreach($a['visas'] as $v){{ $v['libelle'] }}, {{ $v['nom'] }}, {{ $d($v['le']) }}@if(! $loop->last) ; @endif @endforeach</p>@endforeach
<p>Rapport : {{ $rapport && $rapport['statut'] === 'VALIDE' ? 'validé par '.$rapport['decide_par'].' le '.$d($rapport['decide_le']) : 'non validé' }}.</p>
@foreach($ordres as $o)
    <h2>{{ $o['beneficiaire'] }} — {{ $o['reference'] }}</h2>
    <table>
        <tr><th>Passage</th><th>Date</th><th>Lieu</th><th>Constat</th></tr>
        @forelse($o['passages'] as $p)<tr><td>{{ $p['sens'] === 'ARRIVEE' ? 'Arrivée' : 'Départ' }}</td><td>{{ $d($p['date']) }}</td><td>{{ $p['lieu'] }}</td><td>{{ $methodes[$p['methode']] }}, {{ ['CORROBORE' => 'corroboré', 'A_VERIFIER' => 'à vérifier', 'JUSTIFICATIF_REQUIS' => 'justificatif attendu', 'ECARTE' => 'écarté'][$p['resultat']] }}</td></tr>
        @empty<tr><td colspan="4">Aucun passage signalé.</td></tr>@endforelse
    </table>
    @if(count($o['depenses']))
        <table style="margin-top:6px"><tr><th>Dépense</th><th class="d">Déclaré</th><th class="d">Retenu</th></tr>
        @foreach($o['depenses'] as $x)<tr><td>{{ $x['libelle'] }}</td><td class="d">{{ $f($x['montant']) }}</td><td class="d">{{ $f($x['montant_retenu']) }}</td></tr>@endforeach</table>
    @endif
    @if($l = $o['liquidation'])<p>Liquidation {{ $l['statut'] === 'VALIDEE' ? 'validée par '.$l['decidee_par_nom'] : 'à valider' }} : {{ $f($l['indemnites']) }} d’indemnités + {{ $f($l['frais']) }} de frais − {{ $f($l['avance']) }} d’avance = <strong>{{ $f($l['solde']) }}</strong>.</p>@endif
    @foreach($o['versements'] as $v)<p class="petit">{{ $v['type'] === 'AVANCE' ? 'Avance' : 'Reliquat' }} : {{ $f($v['montant']) }}, {{ ['CONFIRME' => 'payé le '.$d($v['le']), 'RECOUVRE' => 'recouvré le '.$d($v['le']), 'A_RECOUVRER' => 'à recouvrer'][$v['statut']] ?? 'non réglé' }}@if($v['reference_operateur']) (transaction {{ $v['reference_operateur'] }})@endif</p>@endforeach
@endforeach
</body>
</html>
