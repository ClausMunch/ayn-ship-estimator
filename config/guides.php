<?php

$jsaux = [
    'type' => 'advertisement',
    'name' => 'Explore JSAUX accessories',
    'description' => 'Browse charging cables, chargers and gaming accessories. Check product compatibility with your device before buying.',
    'url' => 'https://www.jsaux.com?sca_ref=12920699.jMdD04nQMb',
    'cta' => 'Shop JSAUX',
    'coupon' => 'AYNGONNASHIP',
    'disclosure' => 'We may earn a commission from qualifying purchases through this link or code, at no extra cost to you.',
];

return [
    // Null placements produce no markup or whitespace. Set a placement to an
    // array to show a labelled creative. Keep provider scripts in the component.
    'placements' => [
        'home_bottom' => $jsaux,
        'index_top' => $jsaux,
        'article_top' => null,
        'article_bottom' => $jsaux,
        // Example:
        // 'article_bottom' => [
        //     'type' => 'sponsor', // sponsor or advertisement
        //     'name' => 'Partner name',
        //     'description' => 'A short, clearly disclosed partner message.',
        //     'url' => 'https://partner.example',
        //     'cta' => 'Visit partner',
        // ],
    ],
];
