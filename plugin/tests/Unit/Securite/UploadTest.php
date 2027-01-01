<?php

declare(strict_types=1);

namespace Locagest\Tests\Unit\Securite;

use Locagest\Tests\Unit\LocagestUnitTestCase;
use Locagest\Utils\Exceptions\InvalidInputException;
use Locagest\Utils\Upload;

class UploadTest extends LocagestUnitTestCase {

    private function fichier( string $contenu ): array {
        $chemin = tempnam( sys_get_temp_dir(), 'up' );
        file_put_contents( $chemin, $contenu );
        return [ 'tmp_name' => $chemin, 'error' => UPLOAD_ERR_OK, 'size' => strlen( $contenu ) ];
    }

    public function test_accepte_une_image(): void {
        $png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );

        $this->assertSame( 'image/png', Upload::images( $this->fichier( $png ) )[0]['mime'] );
    }

    public function test_refuse_un_script_deguise(): void {
        $this->expectException( InvalidInputException::class );
        Upload::images( $this->fichier( '<?php echo 1;' ) );
    }
}
