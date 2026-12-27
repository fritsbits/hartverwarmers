<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Seizoensgebonden thema's
    |--------------------------------------------------------------------------
    |
    | Fiches over deze kalenderthema's zijn enkel bruikbaar wanneer de dag er
    | nog aankomt. De sleutel is de thema-slug, de waarden zijn woordbegins
    | die het onderwerp in een fichetitel verraden. Thema's die hier niet
    | staan (Dag van de koffie, Wereldyogadag, ...) zijn een aanleiding, geen
    | beperking: hun fiches blijven het hele jaar door bruikbaar.
    |
    */

    'season_bound_themes' => [
        'eerste-kerstdag' => ['kerst', 'adventskrans', 'adventskalender', 'secret santa'],
        'kerstavond' => ['kerst'],
        'oudejaarsavond' => ['oudejaar', 'oudjaar', 'eindejaar', 'nieuwjaar'],
        'nieuwjaar' => ['nieuwjaar'],
        'driekoningen' => ['driekoningen', 'drie koningen', '3 koningen', '3-koningen'],
        'verloren-maandag' => ['verloren maandag'],
        'lichtmis' => ['lichtmis'],
        'carnaval' => ['carnaval'],
        'valentijn' => ['valentijn'],
        'pasen' => ['pasen', 'paas'],
        'moederdag' => ['moederdag'],
        'moederdag-antwerpen' => ['moederdag'],
        'vaderdag' => ['vaderdag'],
        'ronde-van-frankrijk' => ['ronde van frankrijk', 'tour de france'],
        'terug-naar-school' => ['terug naar school', 'schooltijd', 'schooljaar', 'schoolbank'],
        'halloween' => ['halloween', 'griezel'],
        'allerheiligen' => ['allerheiligen'],
        'sint-maarten' => ['sint-maarten', 'sint maarten'],
        'sinterklaas' => ['sinterklaas', 'de sint', 'sint swingo'],
        'poezieweek' => ['poëzieweek', 'poezieweek', 'gedichtendag'],
        'internationale-vrouwendag' => ['vrouwendag'],
        'wereld-bijendag' => ['wereldbijendag', 'wereld bijendag'],
        'dierendag' => ['dierendag', 'werelddierendag'],
    ],

    /*
    | Aan deze thema's hangen ook tijdloze fiches (koffie zetten bij
    | Moederdag). Een koppeling zegt hier dus niets; enkel de titel telt.
    */

    'loosely_linked_themes' => [
        'moederdag',
        'moederdag-antwerpen',
        'vaderdag',
        'allerheiligen',
        'sint-maarten',
        'poezieweek',
        'internationale-vrouwendag',
        'wereld-bijendag',
        'dierendag',
    ],

    /*
    | Seizoenen en maanden, met de maanden waarin een diamantje erover nuttig
    | is. Mei ontbreekt omdat het ook het begin is van "meisje".
    */

    'seasons' => [
        'winter' => [12, 1, 2],
        'lente' => [3, 4, 5],
        'zomer' => [6, 7, 8],
        'herfst' => [9, 10, 11],
        'januari' => [1],
        'februari' => [2],
        'maart' => [3],
        'april' => [4],
        'juni' => [6],
        'juli' => [7],
        'augustus' => [8],
        'september' => [9],
        'oktober' => [10],
        'november' => [11],
        'december' => [12],
    ],

    /*
    | Een thema is op tijd wanneer het minstens zoveel dagen na de toekenning
    | begint, en ten laatste zoveel dagen na het einde van de maand. Zo blijft
    | er tijd om de activiteit voor te bereiden.
    */

    'lead_days' => 7,
    'lookahead_days' => 15,

];
