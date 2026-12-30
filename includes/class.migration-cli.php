<?php
/**
 *
 * @class       WPGenius_Migration_CLI
 * @author      Team WPGenius (Makarand Mane)
 * @category    Admin
 * @package     user-migration/includes
 * @version     1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    class User_Migration_CLI {

        /**
         * Export users with metadata, roles, and password hashes to CSV.
         *
         * ## OPTIONS
         *
         * --file=<file>
         * : The output CSV file path.
         *
         * [--roles=<roles>]
         * : Comma-separated roles to export (e.g., "subscriber,customer").
         *
         * ## EXAMPLES
         *
         *     wp user-migration export --file=users.csv
         *     wp user-migration export --file=customers.csv --roles=subscriber,customer
         *
         * @when after_wp_load
         */
        public function export( $args, $assoc_args ) {
            $file = $assoc_args['file'];
            $filter_roles = isset( $assoc_args['roles'] ) ? explode( ',', $assoc_args['roles'] ) : [];

            $args = [
                'orderby' => 'ID',
                'order'   => 'ASC',
                'number'  => -1,
            ];

            if ( $filter_roles ) {
                $args['role__in'] = $filter_roles;
            }

            $users = get_users( $args );
            $total = count( $users );
            
            WP_CLI::success( "Total $total users found." );

            global $wpdb;
            $cap_key = $wpdb->get_blog_prefix() . 'capabilities';

            $headers = ['ID', 'user_login', 'user_email', 'user_pass', 'display_name', 'user_nicename', 'user_url', 'user_registered', 'roles', 'capabilities'];
            $meta_keys = [];

            foreach ( $users as $user ) {
                $meta = get_user_meta( $user->ID );
                $meta_keys = array_merge( $meta_keys, array_keys( $meta ) );
            }

            $meta_keys = array_unique( $meta_keys );
            $headers = array_merge( $headers, $meta_keys );

            $fp = fopen( $file, 'w' );
            fputcsv( $fp, $headers );

            $counter = 0;

            foreach ( $users as $user ) {
                $row = [
                    $user->ID,
                    $user->user_login,
                    $user->user_email,
                    $user->user_pass,
                    $user->display_name,
                    $user->user_nicename,
                    $user->user_url,
                    $user->user_registered,
                    implode( ',', $user->roles ),
                    maybe_serialize( get_user_meta( $user->ID, $cap_key, true ) ),
                ];

                foreach ( $meta_keys as $key ) {
                    $val = get_user_meta( $user->ID, $key, true );
                    $row[] = is_array( $val ) ? maybe_serialize( $val ) : $val;
                }

                fputcsv( $fp, $row );
                $counter++;
                echo "\rExporting: $counter of $total";
            }

            fclose( $fp );
            WP_CLI::line(""); // Clear progress line
            WP_CLI::success( "$total users exported to $file" );
        }

        /**
         * Import users from CSV with metadata and roles.
         *
         * ## OPTIONS
         *
         * --file=<file>
         * : The input CSV file path.
         *
         * [--roles=<roles>]
         * : Comma-separated roles to filter and import.
         *
         * [--dry-run]
         * : Perform a dry run without actual import.
         *
         * ## EXAMPLES
         *
         *     wp user-migration import --file=users.csv --dry-run
         *     wp user-migration import --file=users.csv
         *     wp user-migration import --file=users.csv --roles=subscriber,customer --dry-run
         *
         * @when after_wp_load
         */
        public function import( $args, $assoc_args ) {
            $file = $assoc_args['file'];
            $dry_run = isset( $assoc_args['dry-run'] );
            $filter_roles = isset( $assoc_args['roles'] ) ? explode( ',', $assoc_args['roles'] ) : [];

            if ( ! file_exists( $file ) ) {
                WP_CLI::error( "File $file not found." );
            }

            $handle = fopen( $file, 'r' );
            $headers = fgetcsv( $handle );
            $rows = [];

            while ( $row = fgetcsv( $handle ) ) {
                $rows[] = array_combine( $headers, $row );
            }

            fclose( $handle );

            global $wpdb;
            $cap_key      = $wpdb->get_blog_prefix() . 'capabilities';
            $core_columns = ['ID', 'user_login', 'user_email', 'user_pass', 'display_name', 'user_nicename', 'user_url', 'user_registered', 'roles', 'capabilities'];

            $imported = 0;
            $skipped = 0;
            $conflicts = [];
            $total = count( $rows );
            $counter = 0;

            foreach ( $rows as $data ) {
                $counter++;

                $user_roles = explode( ',', $data['roles'] );
                if ( $filter_roles && ! array_intersect( $filter_roles, $user_roles ) ) {
                    continue;
                }

                $existing_user = get_user_by( 'id', $data['ID'] );
                if ( $existing_user ) {
                    $conflicts[] = $data;
                    continue;
                }

                // The login and email must be free too, or WordPress ends up with duplicates.
                if ( username_exists( $data['user_login'] ) || email_exists( $data['user_email'] ) ) {
                    WP_CLI::warning( "Skipped {$data['user_login']}: that login or email already belongs to another user." );
                    $skipped++;
                    continue;
                }

                if ( $dry_run ) {
                    WP_CLI::log( "DRY RUN: Would import user ID {$data['ID']} - {$data['user_login']}" );
                    $imported++;
                    continue;
                }

                // wp_insert_user() treats a given ID as an update of an existing user and refuses
                // an ID that does not exist yet, so insert the row directly to keep the original ID.
                $inserted = $wpdb->insert(
                    $wpdb->users,
                    [
                        'ID'              => (int) $data['ID'],
                        'user_login'      => $data['user_login'],
                        'user_pass'       => $data['user_pass'],
                        'user_nicename'   => ! empty( $data['user_nicename'] ) ? $data['user_nicename'] : sanitize_title( $data['user_login'] ),
                        'user_email'      => $data['user_email'],
                        'user_url'        => isset( $data['user_url'] ) ? $data['user_url'] : '',
                        'user_registered' => ! empty( $data['user_registered'] ) ? $data['user_registered'] : current_time( 'mysql', true ),
                        'display_name'    => $data['display_name'],
                    ],
                    [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
                );

                if ( false === $inserted ) {
                    WP_CLI::warning( "Failed to import {$data['user_login']} - " . $wpdb->last_error );
                    $skipped++;
                    continue;
                }

                $user_id = (int) $data['ID'];
                clean_user_cache( $user_id );

                // Restore the remaining meta first, so roles and capabilities set below win.
                foreach ( $headers as $key ) {
                    if ( in_array( $key, $core_columns, true ) ) {
                        continue;
                    }
                    if ( ! isset( $data[ $key ] ) || '' === $data[ $key ] ) {
                        continue;
                    }
                    update_user_meta( $user_id, $key, maybe_unserialize( $data[ $key ] ) );
                }

                $user = new WP_User( $user_id );
                $user->set_role( '' );
                foreach ( $user_roles as $role ) {
                    $role = trim( $role );
                    if ( $role ) {
                        $user->add_role( $role );
                    }
                }

                if ( ! empty( $data['capabilities'] ) ) {
                    update_user_meta( $user_id, $cap_key, maybe_unserialize( $data['capabilities'] ) );
                }

                clean_user_cache( $user_id );

                echo "\rImported: $counter of $total";
                $imported++;
            }

            WP_CLI::line(""); // Clean progress line
            WP_CLI::success( "$imported users imported. $skipped skipped. " . count( $conflicts ) . " conflicts." );

            if ( ! empty( $conflicts ) && ! $dry_run ) {
                $conflict_file = dirname( $file ) . '/conflicts.csv';
                $fp = fopen( $conflict_file, 'w' );
                fputcsv( $fp, $headers );
                foreach ( $conflicts as $row ) {
                    fputcsv( $fp, $row );
                }
                fclose( $fp );

                WP_CLI::warning( count( $conflicts ) . " users were not imported because their ID is already taken on this site. They are listed in $conflict_file." );
            }
        }
    }

    WP_CLI::add_command( 'user-migration', 'User_Migration_CLI' );
}
// END class WPGenius_Migration_CLI