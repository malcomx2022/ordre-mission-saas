{{--
    En-tête mutualisé de TOUS les PDF : identité de l'organisation à gauche, ses
    coordonnées à droite, puis un filet à sa couleur. Compatible DomPDF.
--}}
@php $identite = \App\Support\PdfAssets::identite(); @endphp
@php $couleur = \App\Support\PdfAssets::couleur(); @endphp

<table class="entete-officielle" style="width:100%; border-collapse:collapse; margin-bottom:6px;">
    <tr>
        <td style="vertical-align:middle; width:58%;">
            @if($identite->mention)
                <div style="font-size:9px; color:#6b7280; text-transform:uppercase; letter-spacing:1px;">{{ $identite->mention }}</div>
            @endif
            <div style="font-size:15px; font-weight:bold; color:{{ $couleur }};">{{ $identite->nom }}</div>
            @if($identite->sigle)
                <div style="font-size:10px; color:#4b5563;">{{ $identite->sigle }}</div>
            @endif
        </td>
        <td style="vertical-align:middle; text-align:right; font-size:8.5px; color:#4b5563; line-height:1.55;">
            @foreach(array_filter([$identite->adresse, $identite->telephone ? \App\Support\Langue::dire('Tél :', $langue ?? 'fr').' '.$identite->telephone : null, $identite->email]) as $ligne)
                <div>{{ $ligne }}</div>
            @endforeach
        </td>
    </tr>
</table>
<div style="height:3px; margin:0 0 16px; background:{{ $couleur }};"></div>
