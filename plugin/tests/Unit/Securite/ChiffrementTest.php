<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Brain\Monkey\Functions;
use Locagest\Service\FileService;
use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Crypto;
use Locagest\Utils\Exceptions\LocagestException;

class ChiffrementTest extends LocagestUnitTestCase {

    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'sanitize_file_name' )->returnArg();
        Functions\when( 'wp_mkdir_p' )->alias( fn( $dir ) => is_dir( $dir ) || mkdir( $dir, 0700, true ) );
        Functions\when( 'wp_upload_dir' )->justReturn( [ 'basedir' => '/tmp' ] );
    }

    public function test_le_contenu_chiffre_se_relit(): void {
        $chiffre = Crypto::chiffrer( 'données sensibles' );

        $this->assertStringNotContainsString( 'sensibles', $chiffre );
        $this->assertSame( 'données sensibles', Crypto::dechiffrer( $chiffre ) );
    }

    public function test_un_contenu_altere_est_refuse(): void {
        $chiffre = Crypto::chiffrer( 'facture' );

        $this->expectException( LocagestException::class );
        Crypto::dechiffrer( substr( $chiffre, 0, -1 ) . ( substr( $chiffre, -1 ) === 'a' ? 'b' : 'a' ) );
    }

    public function test_la_photo_de_cheque_est_chiffree_sous_un_nom_non_devinable(): void {
        $files  = new FileService();
        $chemin = $files->save_cheque( 12, 'PHOTO-EN-CLAIR', 'image/png' );

        $this->assertMatchesRegularExpression( '#^locagest/cheques/cheque-12-[0-9a-f]{32}\.png$#', $chemin );
        $disque = file_get_contents( LOCAGEST_CHEQUE_DIR . basename( $chemin ) );
        $this->assertStringNotContainsString( 'PHOTO-EN-CLAIR', $disque );
        $this->assertSame( 'PHOTO-EN-CLAIR', Crypto::dechiffrer( $disque ) );
        $this->assertStringContainsString( 'denied', file_get_contents( LOCAGEST_CHEQUE_DIR . '.htaccess' ) );
    }
}
