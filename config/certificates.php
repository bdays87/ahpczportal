<?php

return [
    /*
     | A practising certificate can only be downloaded once the Council has released it.
     | Set CERTIFICATE_COUNCIL_RELEASE=false to go back to downloading as soon as it is approved.
     */
    'council_release' => env('CERTIFICATE_COUNCIL_RELEASE', true),

    /*
     | Practising certificate renewals need at least this many CPD points, with evidence attached.
     | The points counted are those of the renewal year and the year before it.
     */
    'cpd_minimum_points' => (int) env('CPD_MINIMUM_POINTS', 25),
];
