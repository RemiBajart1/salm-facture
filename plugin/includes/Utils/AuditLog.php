<?php

declare(strict_types=1);

namespace Locagest\Utils;

/** Trace des actions de modification (exigence d'audit). */
class AuditLog {

    public static function log( \WP_REST_Request $request, string $action, array $contexte = [] ): void {
        error_log( sprintf(
            '[LocaGest][AUDIT] user=%d action=%s %s',
            (int) $request->get_param( '_jwt_user_id' ),
            $action,
            wp_json_encode( $contexte )
        ) );
    }
}
