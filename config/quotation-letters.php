<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Quotation letters
    |--------------------------------------------------------------------------
    |
    | The template every letter is written on: Quotation Letter Template.pdf
    | with its placeholders taken out (QuotationLetterPdf has the details),
    | and where each letter's PDF is kept: the private disk, as inquiry files
    | are.
    |
    */

    'template' => resource_path('templates/quotation-letter.pdf'),

    'disk' => env('QUOTATION_LETTER_DISK', env('FILESYSTEM_PRIVATE_DISK', 'local')),

    // How long a download link on S3 lasts.
    'link_minutes' => 5,

    'limits' => [
        // The template's two By: lines: the sales person, then the technical person.
        'preparers' => 2,
        // Stone cards per project, projects (areas) per letter, rows per price table.
        'stones' => 6,
        'areas' => 10,
        'items' => 30,
        'fees' => 8,
    ],

];
