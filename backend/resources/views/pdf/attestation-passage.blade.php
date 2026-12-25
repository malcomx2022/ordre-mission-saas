@php $langue ??= 'fr'; $t = fn (string $s, array $v = []) => \App\Support\Langue::dire($s, $langue, $v); @endphp
<!DOCTYPE html>
<html lang="{{ $langue }}">
<head><meta charset="UTF-8"><title>{{ $t('Attestation de passage') }} {{ $reference }}</title>@include('pdf.partials.style-terrain')</head>
<body>
@include('pdf.partials.entete')
<h1>{{ $t('Attestation de passage') }}</h1>
<table class="champs">
    <tr><td class="label">{{ $t('Ordre de mission') }}</td><td><strong>{{ $reference }}</strong></td></tr>
    <tr><td class="label">{{ $t('Personne(s) en mission') }}</td><td><strong>{{ implode(', ', $personnes) }}</strong></td></tr>
    <tr><td class="label">{{ $t('Objet') }}</td><td>{{ $mission->objet }}</td></tr>
    <tr><td class="label">{{ $t('Destination et dates prévues') }}</td><td>{{ $t(':lieu, du :du au :au', ['lieu' => $mission->destination, 'du' => $mission->date_depart->format('d/m/Y'), 'au' => $mission->date_retour->format('d/m/Y')]) }}</td></tr>
</table>
<h2>{{ $t('Passages') }}</h2>
@if($vierge)
    <table>
        <tr><th>{{ $t('Lieu') }}</th><th>{{ $t('Arrivée le') }}</th><th>{{ $t('Départ le') }}</th></tr>
        @for($i = 0; $i < 3; $i++)<tr><td style="height:26px;width:50%">&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>@endfor
    </table>
    <p>{{ $t('Observations :') }}</p><div class="cadre" style="height:60px"></div>
    <h2>{{ $t('Personne qui reçoit la mission') }}</h2>
    <table class="champs"><tr>
        <td style="width:50%"><div class="cadre">{{ $t('Nom et fonction :') }}</div></td><td><div class="cadre">{{ $t('Date, signature et cachet :') }}</div></td>
    </tr></table>
@else
    <table>
        <tr><th>{{ $t('Passage') }}</th><th>{{ $t('Date') }}</th><th>{{ $t('Lieu') }}</th><th>{{ $t('Constaté par') }}</th><th>{{ $t('Responsable du constat') }}</th></tr>
        @foreach($passages as $p)<tr><td>{{ $t($p['sens']) }}</td><td>{{ $p['date'] }}</td><td>{{ $p['lieu'] }}</td><td>{{ $t($p['moyen']) }}</td><td>{{ $p['par'] ?? '—' }}</td></tr>@endforeach
    </table>
    @if(filled($observation ?? null))<p><strong>{{ $t('Observation :') }}</strong> {{ $observation }}</p>@endif
    <p class="petit">{{ $t('Cette attestation constate un passage. Elle ne vaut ni validation du travail rendu, ni ordre de paiement.') }}</p>
@endif
<p class="petit">{{ $pied }}@if($controle) {{ $t('Code de contrôle : :code.', ['code' => $controle]) }}@endif</p>
</body>
</html>
