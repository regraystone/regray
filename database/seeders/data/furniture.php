<?php

/*
 * The furniture on the home page, in its order there. `thumbnail_path` is where
 * the photograph lives on the public disk: committed at
 * storage/app/public/<thumbnail_path> locally, like the stone and project
 * photographs, and put in the bucket on AWS with
 * scripts/upload-catalog-images.sh.
 *
 * A piece's other photographs go in an optional `images` list of paths,
 * kept the same way: its page shows the thumbnail large and, with them, every
 * photo below it to pick from.
 *
 * A table's `table_shape` and `table_base_design` are its own choices, by
 * slug (data/detail_fields.php: Table shape, and the base design question of
 * its table service), which its Inquire button picks.
 */
return [
    [
        'slug' => 'alora',
        'table_shape' => 'rounded-rectangle',
        'table_base_design' => 'sphere-accent-pedestal',
        'name' => 'Rounded Rectangle Center Table',
        'furniture_type' => 'Center & Side Tables',
        'description' => 'A sophisticated center table featuring natural stone surfacing and refined craftsmanship, designed to anchor modern living spaces.',
        'thumbnail_path' => 'furniture/7d54e2740ed811b994f831e3af754ca8.jpg',
    ],
    [
        'slug' => 'arte-di-casa',
        'table_shape' => 'oval',
        'table_base_design' => 'x-base-v1',
        'name' => 'Oval Dining Table',
        'furniture_type' => 'Dining Tables',
        'description' => 'An exquisite dining table crafted with premium natural stone and robust foundational support, combining luxury and durability for memorable gatherings.',
        'thumbnail_path' => 'furniture/0a112479bb8e701411f5c2e3274af0b9.jpg',
    ],
    [
        'slug' => 'calma',
        'table_shape' => 'square',
        'table_base_design' => 'half-moon',
        'name' => 'Square Center Table',
        'furniture_type' => 'Center & Side Tables',
        'description' => 'Clean lines and organic stone textures define this center table, offering understated elegance and functional surface area.',
        'thumbnail_path' => 'furniture/b6c81ed111c85084263297d367583bc6.jpg',
    ],
    [
        'slug' => 'casa',
        'table_shape' => 'rounded-rectangle',
        'table_base_design' => 'diamond',
        'name' => 'Diamond Base Dining Table',
        'furniture_type' => 'Dining Tables',
        'description' => 'Designed for contemporary homes, this dining table showcases the stunning natural veining of fine stone paired with architectural bases.',
        'thumbnail_path' => 'furniture/33874d758996041a2d0767401ac754f7.jpg',
    ],
    [
        'slug' => 'linea',
        'table_shape' => 'rectangular',
        'table_base_design' => 'close-cage',
        'name' => 'Rectangular Dining Table',
        'furniture_type' => 'Dining Tables',
        'description' => 'This dining table presents a sleek silhouette with refined stone finishes, bringing sculptural presence to any dining interior.',
        'thumbnail_path' => 'furniture/f8da1c9cabb3b4c2c3a1bafc95698033.jpg',
    ],
    [
        'slug' => 'morena',
        'table_shape' => 'rounded-rectangle',
        'table_base_design' => 'clover-v2',
        'name' => 'Clover Base Dining Table',
        'furniture_type' => 'Dining Tables',
        'description' => 'A statement dining piece featuring bold stone slab surfaces and master fabrication, built to host grand occasions.',
        'thumbnail_path' => 'furniture/c7ff08ee0520c249748a36b08f97bd56.jpg',
    ],
];
