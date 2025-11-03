<?php
/**
 * Google Drive API endpoints using Google Client Library.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\App\Endpoints\V1;

// Abort if called directly.
defined( 'WPINC' ) || die;

use Exception;
use WPMUDEV\PluginTest\Base;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;


use Google\Client as Google_Client;
use Google\Service\Drive as Google_Service_Drive;
use Google\Service\Drive\DriveFile as Google_Service_Drive_DriveFile;
use Google\Exception as Google_Exception;


class Drive_API extends Base {

	/**
	 * Google Client instance.
	 *
	 * @var Google_Client
	 */
	private $client;

	/**
	 * Google Drive service.
	 *
	 * @var Google_Service_Drive
	 */
	private $drive_service;

	/**
	 * OAuth redirect URI.
	 *
	 * @var string
	 */
	private $redirect_uri;

	/**
	 * Google Drive API scopes.
	 *
	 * @var array
	 */
	private $scopes = array(
		Google_Service_Drive::DRIVE_FILE,
		Google_Service_Drive::DRIVE_READONLY,
	);

	/**
	 * Initialize the class.
	 */
	public function init() {
		$this->redirect_uri = home_url( '/wp-json/wpmudev/v1/drive/callback' );
		
		$this->setup_google_client();

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Setup Google Client.
	 */
	private function setup_google_client() {
		$auth_creds = get_option( 'wpmudev_plugin_tests_auth', array() );
		
		if ( empty( $auth_creds['client_id'] ) || empty( $auth_creds['client_secret'] ) ) {
			return;
		}

		$this->client = new Google_Client();
		$this->client->setClientId( $auth_creds['client_id'] );
		$this->client->setClientSecret( $auth_creds['client_secret'] );
		$this->client->setRedirectUri( $this->redirect_uri );
		$this->client->setScopes( $this->scopes );
		$this->client->setAccessType( 'offline' );
		$this->client->setPrompt( 'consent' );

		// Set access token if available
		$access_token = get_option( 'wpmudev_drive_access_token', '' );
		if ( ! empty( $access_token ) ) {
			$this->client->setAccessToken( $access_token );
		}

		$this->drive_service = new Google_Service_Drive( $this->client );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes() {
		// Save credentials endpoint
		register_rest_route( 'wpmudev/v1/drive', '/save-credentials', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save_credentials' ),
			'permission_callback' => '__return_true',
		) );

		// Authentication endpoint
		register_rest_route( 'wpmudev/v1/drive', '/auth', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'start_auth' ),
			'permission_callback' => '__return_true',
		) );

		// OAuth callback
		register_rest_route( 'wpmudev/v1/drive', '/callback', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'handle_callback' ),
			'permission_callback' => '__return_true',
		) );

		// List files
		register_rest_route( 'wpmudev/v1/drive', '/files', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'list_files' ),
			'permission_callback' => '__return_true',
		) );

		// Upload file
		register_rest_route( 'wpmudev/v1/drive', '/upload', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'upload_file' ),
			'permission_callback' => '__return_true',
		) );

		// Download file
		register_rest_route( 'wpmudev/v1/drive', '/download', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'download_file' ),
			'permission_callback' => '__return_true',
		) );

		// Create folder
		register_rest_route( 'wpmudev/v1/drive', '/create-folder', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'create_folder' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * Save Google OAuth credentials.
	 */
	public function save_credentials( WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to perform this action', 'wpmudev-plugin-test' ),
				array( 'status' => 403 )
			);
		}

		// Get sent data
		$client_id     = $request->get_param( 'client_id' );
		$client_secret = $request->get_param( 'client_secret' );

		// Validation
		if ( empty( $client_id ) || empty( $client_secret ) ) {
			return new WP_Error(
				'invalid_request',
				__( 'Missing or invalid credentials', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		$client_id     = sanitize_text_field( $client_id );
		$client_secret = sanitize_text_field( $client_secret );
		$credentials   = array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
		);

		// Update credentiels
		update_option( 'wpmudev_plugin_tests_auth', $credentials );

		// --- Delete old saved tokens to force authentication  ---
		delete_option('wpmudev_drive_access_token');
		delete_option('wpmudev_drive_refresh_token');
		delete_option('wpmudev_drive_token_expires');

		
		$this->setup_google_client();

		// Response REST
		return rest_ensure_response( array(
			'success' => true,
			'message' => __( 'Credentials saved successfully. Please authorize your account to Google Drive.', 'wpmudev-plugin-test' ),
		) );
	}


	/**
	 * Start Google OAuth flow.
	 */
	public function start_auth() {
		if ( ! $this->client ) {
			return new WP_Error(
				'missing_credentials',
				'Google OAuth credentials not configured',
				array( 'status' => 400 )
			);
		}

		try {
			$authUrl = $this->client->createAuthUrl();

			return array(
				'success' => true,
				'authUrl' => $authUrl,
			);
		} catch ( Exception $e ) {
			return new WP_Error(
				'authUrl_error',
				'Failed to generate Google OAuth URL: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}


	/**
	 * Handle OAuth callback.
	 */
	public function handle_callback() {
		$code = $_GET['code'] ?? '';

		if ( empty( $code ) ) {
			wp_die( 'Authorization code not received.' );
		}

		try {
			$access_token = $this->client->fetchAccessTokenWithAuthCode( $code );

			if ( isset( $access_token['error'] ) ) {
				wp_die( 'Failed to get access token: ' . esc_html( $access_token['error_description'] ?? $access_token['error'] ) );
			}

			// Save access token and refresh token
			update_option( 'wpmudev_drive_access_token', $access_token );
			if ( isset( $access_token['refresh_token'] ) ) {
				update_option( 'wpmudev_drive_refresh_token', $access_token['refresh_token'] );
			}
			update_option( 'wpmudev_drive_token_expires', time() + ($access_token['expires_in'] ?? 3600) );

			// Redirect to admin page
			wp_redirect( admin_url( 'admin.php?page=wpmudev_plugintest_drive&auth=success' ) );
			exit;

		} catch ( Exception $e ) {
			wp_die( 'Google OAuth callback failed: ' . esc_html( $e->getMessage() ) );
		}
	}



	/**
	 * Ensure we have a valid access token.
	 */
	private function ensure_valid_token() {
		if ( ! $this->client ) {
			return false;
		}

		$token = get_option( 'wpmudev_drive_access_token', null );

		if ( $token ) {
			$this->client->setAccessToken( $token );
		}

		// Refresh if expired
		if ( $this->client->isAccessTokenExpired() ) {
			$refresh_token = get_option( 'wpmudev_drive_refresh_token', '' );

			if ( empty( $refresh_token ) ) {
				return false;
			}

			try {
				$new_token = $this->client->fetchAccessTokenWithRefreshToken( $refresh_token );

				if ( isset( $new_token['error'] ) ) {
					return false;
				}

				update_option( 'wpmudev_drive_access_token', $new_token );
				update_option( 'wpmudev_drive_token_expires', time() + ($new_token['expires_in'] ?? 3600) );

				$this->client->setAccessToken( $new_token );

				return true;
			} catch ( Exception $e ) {
				return false;
			}
		}

		return true;
	}


	/**
	 * List files in Google Drive.
	 */
	public function list_files( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', 'Not authenticated with Google Drive', array( 'status' => 401 ) );
		}

		$page_size = $request->get_param('pageSize') ?: 10;
		$page_token = $request->get_param('pageToken') ?: null;

		try {
			$options = [
				'pageSize' => $page_size,
				'q' => 'trashed=false',
				'orderBy' => 'modifiedTime desc',
				'fields' => 'nextPageToken, files(id,name,mimeType,size,modifiedTime,webViewLink,webContentLink)',
			];

			if ($page_token) {
				$options['pageToken'] = $page_token;
			}

			$results = $this->drive_service->files->listFiles( $options );
			$files   = $results->getFiles();

			$file_list = [];
			foreach ( $files as $file ) {
				$file_list[] = [
					'id' => $file->getId(),
					'name' => $file->getName(),
					'mimeType' => $file->getMimeType(),
					'size' => $file->getSize(),
					'modifiedTime' => $file->getModifiedTime(),
					'webViewLink' => $file->getWebViewLink(),
					'webContentLink' => $file->getWebContentLink(),
				];
			}

			return rest_ensure_response([
				'success' => true,
				'files' => $file_list,
				'nextPageToken' => $results->getNextPageToken() ?: null,
			]);

		} catch ( Exception $e ) {
			return new WP_Error( 'api_error', $e->getMessage(), [ 'status' => 500 ] );
		}
	}

	/**
	 * Upload file to Google Drive.
	 */
	
	public function upload_file( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error(
				'no_access_token',
				'Not authenticated with Google Drive',
				array( 'status' => 401 )
			);
		}

		$files = $request->get_file_params();
		
		if ( empty( $files['file'] ) ) {
			return new WP_Error(
				'no_file',
				'No file provided',
				array( 'status' => 400 )
			);
		}

		$file = $files['file'];

		// Verify PHP upload errors
		if ( $file['error'] !== UPLOAD_ERR_OK ) {
			return new WP_Error(
				'upload_error',
				'File upload error',
				array( 'status' => 400 )
			);
		}

		// --- Validation type & size ---
		$allowed_types = [ 'image/jpeg', 'image/png', 'application/pdf' ];
		$max_size      = 5 * 1024 * 1024; // 5MB

		if ( ! in_array( $file['type'], $allowed_types ) ) {
			return new WP_Error(
				'invalid_type',
				'File type not allowed',
				array( 'status' => 400 )
			);
		}

		if ( $file['size'] > $max_size ) {
			return new WP_Error(
				'file_too_large',
				'File exceeds maximum size',
				array( 'status' => 400 )
			);
		}

		try {
			// Create meta data of Google drive file
			$drive_file = new Google_Service_Drive_DriveFile();
			$drive_file->setName( sanitize_file_name( $file['name'] ) );

			$result = $this->drive_service->files->create(
				$drive_file,
				array(
					'data'       => file_get_contents( $file['tmp_name'] ),
					'mimeType'   => $file['type'],
					'uploadType' => 'multipart',
					'fields'     => 'id,name,mimeType,size,webViewLink,webContentLink',
				)
			);

			// Response REST
			return new WP_REST_Response(
				array(
					'success' => true,
					'file'    => array(
						'id'          => $result->getId(),
						'name'        => $result->getName(),
						'mimeType'    => $result->getMimeType(),
						'size'        => $result->getSize(),
						'webViewLink' => $result->getWebViewLink(),
						'webContentLink' => $result->getWebContentLink(),
					),
				)
			);

		} catch ( Exception $e ) {
			return new WP_Error(
				'upload_failed',
				'Google Drive upload failed: ' . $e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}


	/**
	 * Download file from Google Drive.
	 */
	public function download_file( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', 'Not authenticated with Google Drive', array( 'status' => 401 ) );
		}

		$file_id = $request->get_param('file_id');
		if ( empty($file_id) ) {
			return new WP_Error('missing_file_id', 'File ID is required', array('status'=>400));
		}

		try {
			// Get file metadata including webContentLink
			$file = $this->drive_service->files->get($file_id, [
				'fields' => 'id,name,mimeType,size,webContentLink'
			]);

			// Return the public download URL
			return rest_ensure_response([
				'success'     => true,
				'downloadUrl' => $file->getWebContentLink(),
				'filename'    => $file->getName(),
			]);

		} catch ( Exception $e ) {
			return new WP_Error('download_failed', $e->getMessage(), ['status' => 500]);
		}
	}
	
	/**
	 * Create folder in Google Drive.
	 */
	public function create_folder( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', 'Not authenticated with Google Drive', array( 'status' => 401 ) );
		}

		$name = $request->get_param( 'name' );

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Folder name is required', array( 'status' => 400 ) );
		}

		try {
			$folder = new Google_Service_Drive_DriveFile();
			$folder->setName( sanitize_text_field( $name ) );
			$folder->setMimeType( 'application/vnd.google-apps.folder' );

			$result = $this->drive_service->files->create( $folder, array(
				'fields' => 'id,name,mimeType,webViewLink,webContentLink',
			) );

			return new WP_REST_Response( array(
				'success' => true,
				'folder'  => array(
					'id'          => $result->getId(),
					'name'        => $result->getName(),
					'mimeType'    => $result->getMimeType(),
					'webViewLink' => $result->getWebViewLink(),
					'webContentLink' => $result->getWebContentLink(),
					
				),
			) );

		} catch ( Exception $e ) {
			return new WP_Error( 'create_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

}