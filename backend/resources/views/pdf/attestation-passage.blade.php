<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><title>Attestation de passage {{ $reference }}</title>@include('pdf.partials.style-terrain')</head>
<body>
@include('pdf.partials.entete')
<h1>Attestation de passage</h1>
<table class="champs">
    <tr><td class="label">Ordre de mission</td><td><strong>{{ $reference }}</strong></td></tr>
    <tr><td class="label">Personne(s) en mission</td><td><strong>{{ implode(', ', $personnes) }}</strong></td></tr>
    <tr><td class="label">Objet</td><td>{{ $mission->objet }}</td></tr>
    <tr><td class="label">Destination et dates prévues</td><td>{{ $mission->destination }}, du {{ $mission->date_depart->format('d/m/Y') }} au {{ $mission->date_retour->format('d/m/Y') }}</td></tr>
</table>
<h2>Passages</h2>
@if($vierge)
    <table>
        <tr><th>Lieu</th><th>Arrivée le</th><th>Départ le</th></tr>
        @for($i = 0; $i < 3; $i++)<tr><td style="height:26px;width:50%">&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>@endfor
    </table>
    <p>Observations :</p><div class="cadre" style="height:60px"></div>
    <h2>Personne qui reçoit la mission</h2>
    <table class="champs"><tr>
        <td style="width:50%"><div class="cadre">Nom et fonction :</div></td><td><div class="cadre">Date, signature et cachet :</div></td>
    </tr></table>
@else
    <table>
        <tr><th>Passage</th><th>Date</th><th>Lieu</th><th>Constaté par</th><th>Responsable du constat</th></tr>
        @foreach($passages as $p)<tr><td>{{ $p['sens'] }}</td><td>{{ $p['date'] }}</td><td>{{ $p['lieu'] }}</td><td>{{ $p['moyen'] }}</td><td>{{ $p['par'] ?? '—' }}</td></tr>@endforeach
    </table>
    @if(filled($observation ?? null))<p><strong>Observation :</strong> {{ $observation }}</p>@endif
    <p class="petit">Cette attestation constate un passage. Elle ne vaut ni validation du travail rendu, ni ordre de paiement.</p>
@endif
<p class="petit">{{ $pied }}@if($controle) Code de contrôle : {{ $controle }}.@endif</p>
</body>
</html>
