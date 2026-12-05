<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Regray Stone's stone photos, sharper: each seeded photo is replaced by an
 * HD one (1200 px wide, was about 470), under a new file name so the bucket
 * and browsers fetch it afresh. A stone, stone type or gallery photo still on
 * a seeded photo moves to its HD one; a photo uploaded on the Products page
 * stays. Cobblestone's two photos, on production only, are here too. Golden
 * Black Marquina has no HD photo yet and keeps its own. The new files have to
 * be in the public bucket first (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, string> Each seeded photo and its HD one. */
    private const PHOTOS = [
        'stones/a2a72c93b7369e681b72f0e05380df17.png' => 'stones/8816dd2cf81c2c505bb053504ff524ed.jpg', // Arabescato White
        'stones/4b683a754fea6cc2e9c52669a4c2ca34.png' => 'stones/9e513d864490e47e6424519605cc535c.jpg', // Arancia
        'stones/32429db4b70ad914e80ab79f031e4263.png' => 'stones/8be88802383c40352d4a0097282b83fb.jpg', // Arctic Pink
        'stones/5b7cb3dae550009c37ad0cb518f4d09f.png' => 'stones/c64f99a9bc853c616819d81dacda57ac.jpg', // Avocado Green III
        'stones/eefc96706013c0c8bf929d7143e1f56a.png' => 'stones/fa632f5223d8009eae9738b3d7a6c709.jpg', // Baltico Blue III
        'stones/bac6a5d8d41046a9fe8cb35205cbd34c.png' => 'stones/85f0ac6b2e24f4adfcfea20a1ad08e44.jpg', // Beige
        'stones/0c9c1c489733b01dba5b0bfeb3b1635f.png' => 'stones/dacf54738a610f16546c6a001cff87c8.jpg', // Bellagio Amber
        'stones/1715fd73a1ddbc8f8ae32158bd35ae4a.png' => 'stones/bd08d10557d5e0d57b47a4d6fdeb028b.jpg', // Bronze Sand Granite
        'stones/a8c1729fa512d993142a14cb76ecbba8.png' => 'stones/c20aa5f0dc5d0c8e5224e546811cc3f3.jpg', // Bulgari White
        'stones/473e456b584629db88130d3b78d2d1fc.png' => 'stones/333cb09c443f2d7d544b23f8c0f632df.jpg', // Burberry Pink
        'stones/bd3d111d2dd7905d9641475abecc9596.png' => 'stones/3ab83ca8b7fc58ce1bfd13fd63de8e0f.jpg', // Calacatta
        'stones/f6d2208c50cbbdc0f14c7406c60db39e.png' => 'stones/f05c16afbe3f184c7e277103a3eacf25.jpg', // Calacatta Viola I
        'stones/27898ee4c63efe8d4005c8e9153d85d4.png' => 'stones/b3411c070717e71e16b54c307203fc5d.jpg', // Calacatta Viola II
        'stones/ff2534f167572ee010073cecb0eaac95.png' => 'stones/ff570d227b8d1ff2e7c22518f5ea913c.jpg', // Carrara White
        'stones/3296217e5c4e67912a97116405d727a8.png' => 'stones/905f03c469472653d28b493c95e2cfc4.jpg', // Cipollino Ondulato II
        'stones/af3d57fe518624824aa1ee1e9ffadc75.png' => 'stones/3802c6e9b8b8f3f41153238295b6acb6.jpg', // Classical Green
        'stones/24a81dac84104f3cb046a83c6972c280.png' => 'stones/1c67ab689440d64751dae32b89b90648.jpg', // Colorful Impression
        'stones/8f7804fd9673f34737ecd0c1dfca9723.png' => 'stones/d409ecf0a1d411c9d76fdd38416c951a.jpg', // Cosmic Black
        'stones/8cdbde2f54d5b6bb802b7b34cb5ac407.png' => 'stones/b7a1891093d0b0e6ecbc36976787ed12.jpg', // Crema Marfil
        'stones/1f5c3b456d0f69aa6f854310f81348ed.png' => 'stones/3ea88fb1ade9b7e6afc7140226101cec.jpg', // Crystal Beige Marble
        'stones/f0dc7d8531ffaba69e5d4da2866728eb.png' => 'stones/c605f9e82a7f701e0b24ac389c7d4df8.jpg', // Crystal Gray Marble
        'stones/8a5822b577d606de90e2dd3130365e4e.png' => 'stones/b1cc9d0f8af5fedb462d4e36c9cd1b6e.jpg', // Crystal White Marble
        'stones/228a7cf8b1c31f44826566f237a87bd0.png' => 'stones/9d1f3a78f960a3bb6bb4274dcb699766.jpg', // Emperador
        'stones/402c91800f583d2c9c6243f0a54b910a.png' => 'stones/f74046aba4ce6a5de12fa53a0bf28d7c.jpg', // Fendi Blu Gray
        'stones/20845a043f5abd823694192363b27458.png' => 'stones/19cc66248eaa652466b67efccc8d5ca4.jpg', // Flamed + Brushed - Black
        'stones/ef03fcfd4ff0e6063df004f6b897fe7a.png' => 'stones/2a62d17270688c1029ac96767d8fce6e.jpg', // Flamed + Brushed - Black (Cobblestone)
        'stones/c94dee4e4049681982c90ce1295c3a09.png' => 'stones/b41794810d418d62053929c013f184b0.jpg', // Flamed - Gray
        'stones/303335ce8c8f17b45f25f5d6cb8ed7ac.png' => 'stones/f77321719b256008a647231da65a7486.jpg', // Flamed - Gray (Cobblestone)
        'stones/71a8f35afcf3eed0c65fdf877482a027.png' => 'stones/d64ae6ee81b93622a0af67e9a2d8a037.jpg', // Follaje Rosa II
        'stones/f0f1c7dcaf60b497dfb781d237c3e38e.png' => 'stones/a95acae9230cab5dc9549f3a65c23013.jpg', // Glacier White
        'stones/dbd53cae91072a0db6eaa32211c9638d.png' => 'stones/e862d47f9ac6e55248fd04a7470e1165.jpg', // Gold Vein Limetone
        'stones/1615cbbdf1ed29f40766804cc35991dc.png' => 'stones/993749b4efdebacab893c2ae77d92b50.jpg', // Golden Fusion
        'stones/4ba1a205f3e99bf2249f4d8e3e5f1a1e.png' => 'stones/4dade4f4e3206e187e4b2a5763401581.jpg', // Golden Pearl Onyx
        'stones/c8c3655638b1929a14fc5cb97319270f.png' => 'stones/5bf086c1380c25617a0c3bac8753079c.jpg', // Gray
        'stones/cb4097f6ca038f2ca2751c277fd7e51b.png' => 'stones/978790e9f3bd13a2d92fe3a1ed6d893e.jpg', // Green Crystal
        'stones/14b016f12102bde64dda5038253dc291.png' => 'stones/ae9b350fba1c00bcdd3050a59d444bea.jpg', // Ikarus White
        'stones/8c43d1c8474157f6cc3891b4f2f28129.png' => 'stones/087bfc04c0dd2a4329df95e177a50bdf.jpg', // Imperial Gold
        'stones/6ca3acbc134a9001fb9d110f576f08e9.png' => 'stones/8b369ccd7d2ba1d70eff11cf36a5fcb6.jpg', // Imperial Green
        'stones/c9bcb7e62823662558eb9edd381dd471.png' => 'stones/3c1dff4e66d908e585c2b7304d9193a9.jpg', // Ivory Limestone
        'stones/7970e07ed9916bc7b1f49508a8f5a1ba.png' => 'stones/90f46710db5be26ec94def2940e3d410.jpg', // La Luz
        'stones/9d257b787fad628a1b5e1abe89b85821.png' => 'stones/b24e5e3ea902ef33232e6c324198656e.jpg', // Laurent Black
        'stones/069a8259b7fdadc758f4fe79a2f1212c.png' => 'stones/477713738a1753069ee92bf16562ecbe.jpg', // Limestone II
        'stones/279e3525fdcabefe00ca161b43c4a616.png' => 'stones/8ce9a66476088ce46a98f47b771a11e5.jpg', // Lumia
        'stones/86edf5bf49016facc5f530e465a16c9c.png' => 'stones/521f9c155e3e4c0704b6b0c768fef8ed.jpg', // Macabus White
        'stones/66a3a2879457342deb4feb85a1ff0bcf.png' => 'stones/0b9e3766d7f7075c5c715fd0dedc9409.jpg', // Misty Beige
        'stones/212e74cd1b551f1c8c6106890c05aae7.png' => 'stones/fa5c978c4f33fbc6687a91ebf0c44787.jpg', // Mont Blanc
        'stones/597fb4392dc232b239d1264c0d36eb12.png' => 'stones/b20f913f9682c602c70e2fcd17bda109.jpg', // Nero Marquina
        'stones/6731817278576f313caa9d31e09a516b.png' => 'stones/91d7c128bffc10453a6190c2383feaa3.jpg', // Nimbus Granite
        'stones/1fb226ee943af210b9d88bc0a5a013cd.png' => 'stones/75f43731d8ceb638da8d07e90934de30.jpg', // Ocean Blue (Leather)
        'stones/566c04da147d7a6581559b9aa6da1f95.png' => 'stones/d66f68570578f66cc05b3463cae6e396.jpg', // Ora Luz
        'stones/c557e2d01f757f5e9711cadc860f472c.png' => 'stones/6872db6f41db3d4a53548650ca960489.jpg', // Orion
        'stones/083119cb43c5a7baef0d176abf185e0d.png' => 'stones/7753daf5bc36de5156b2aa537991492c.jpg', // Palazza Bianco
        'stones/4702e130229372e2ade94736c70ce380.png' => 'stones/faefef94744cbc6abd31a25bef50c897.jpg', // Panda White
        'stones/1fa0f95ce528c8a7b130448fb68db6be.png' => 'stones/2de6504667972d573f97e2c17865d721.jpg', // Pardo Brown I
        'stones/fbb57689f0a43650fb830f056ed1dfe4.png' => 'stones/ea0be5c0d3e8c3358e2150fbf1353878.jpg', // Pardo Brown II
        'stones/e0c134c45b4fd0ccd3141acff968878d.png' => 'stones/f3979f130a14c747f65a1f9686bd13c1.jpg', // Piazza Royale
        'stones/2c97834e9a7581354206c6fd3261a7ea.png' => 'stones/9378c64b6d4ed2d9d313df68d4d06742.jpg', // Picasso
        'stones/a169f9acbb4a8e8ef8b3f309aa3224a7.png' => 'stones/a312fb0bdbc91aed20c5bf3f59adec0c.jpg', // Prisma II
        'stones/0e9ec3617fab7e1cab37d30b35437337.png' => 'stones/94a6bed0bad3e977daa972296848b142.jpg', // Rosso Levanto
        'stones/e40a35afc985c2d6a5019a6410dfd444.png' => 'stones/36d2710fb4abe65932f8b076d391865e.jpg', // Royal White III
        'stones/48fe4b787c9fe11bbe05a3b8e2409161.png' => 'stones/42e9383cbfcbe9658d133d63d40c4311.jpg', // Salmon Pink
        'stones/989e490404798231e7cad1ccca3869e7.png' => 'stones/91462a4aae80a7d56f669c4e3afde2bd.jpg', // Selene
        'stones/278970ab37851866d2ee11f705c2b032.png' => 'stones/1cdb978fed3132809b2801178c9286ea.jpg', // Shangrila Pearl White
        'stones/61042c492124b58138ec1774ff7e1a4f.png' => 'stones/68385fc9c5bb2dd702eb51d8d0643587.jpg', // Shutter Bronze Granite
        'stones/da50847b533363f3d4f4b7bb33abcd8c.png' => 'stones/f9370ed961db0f79cabee2d1bef5e106.jpg', // Shutter Grey Granite
        'stones/6465a09fc05bbe65a6bf47d29230f211.png' => 'stones/a60ece74ea583d696d1892925f05c1fb.jpg', // Sienna White
        'stones/9609b19a9fdfe36cd384b8530f21a9b3.png' => 'stones/d2f74b972c3082227ae0c31dd06cb883.jpg', // Silver
        'stones/e89704d00e5335c7dadc7fb262032bc8.png' => 'stones/769c8a9df8e35a7d2a6e4637393cccfa.jpg', // Star White
        'stones/51500690352a53c1478bb7c601d0ffa6.png' => 'stones/20a6c46079361f7188eee57cdefe6cfb.jpg', // Taj Mahal (Polished) and (leather)
        'stones/ed029bc5ca18196f3bd479cde9d8e2fa.png' => 'stones/f609716b41394375ed486885b9c706bb.jpg', // Verdi Alpi
        'stones/35cd4e7836a5d4c8df5163d3c42e36f3.png' => 'stones/ac75cfcffeb09f59a107cb3642f47046.jpg', // Veymont Green
        'stones/b015c44067b0478b73703b2184ca30e3.png' => 'stones/d003797575bef1670f8f5fe97fa4c157.jpg', // Volere II
        'stones/e077cee8b1f24629145a7074fdea5451.png' => 'stones/fdf360917bb2a52c65ceb9948151ce3e.jpg', // Warm Beige Granite
        'stones/b4da4b80ebb8a8e30fccce7564dbfa1f.png' => 'stones/8b26d28de9cb01a7084a3bd46719f8ba.jpg', // Warrior
        'stones/f6aae9c7bf39e9d0550e224e90441c97.png' => 'stones/4947020a6b4a03505c747644a794d424.jpg', // White
    ];

    /** @var array<string, string> Each table and the column holding a stone photo. */
    private const COLUMNS = [
        'stones' => 'thumbnail_path',
        'stone_types' => 'thumbnail_path',
        'stone_images' => 'path',
    ];

    public function up(): void
    {
        $this->move(self::PHOTOS);
    }

    public function down(): void
    {
        $this->move(array_flip(self::PHOTOS));
    }

    /** @param  array<string, string>  $photos  Each photo to move from, and the one to move to. */
    private function move(array $photos): void
    {
        DB::transaction(function () use ($photos): void {
            foreach (self::COLUMNS as $table => $column) {
                foreach ($photos as $from => $to) {
                    DB::table($table)->where($column, $from)->update([$column => $to]);
                }
            }
        });
    }
};
