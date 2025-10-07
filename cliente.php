<?php
/**
 * Plugin Name: Inmovilla Connector for JetEngine
 * Description: Conecta WordPress con la API de Inmovilla y expone los datos a JetEngine mediante la REST API.
 * Version: 1.0.0
 * Author: Inmovilla Integration
 * Text Domain: inmovilla-connector
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/apiinmovilla.php';

define('DEPURAR_API_INMOVILLA', false);

if (!class_exists('Inmovilla_Connector')) {
    final class Inmovilla_Connector
    {
        private const OPTION_KEY = 'inmovilla_connector_options';
        private const DEFAULT_LANGUAGE = 1;

        /**
         * Inicializa los hooks necesarios.
         */
        public static function init(): void
        {
            $instance = new self();
            $instance->hooks();
        }

        /**
         * Registra hooks de WordPress.
         */
        private function hooks(): void
        {
            add_action('admin_init', array($this, 'register_settings'));
            add_action('admin_menu', array($this, 'register_settings_page'));
            add_action('rest_api_init', array($this, 'register_rest_routes'));
        }

        /**
         * Registra los ajustes necesarios para almacenar las credenciales de la API.
         */
        public function register_settings(): void
        {
            register_setting(
                'inmovilla_connector_options_group',
                self::OPTION_KEY,
                array(
                    'sanitize_callback' => array($this, 'sanitize_options'),
                    'type'              => 'array',
                    'default'           => array(),
                )
            );

            add_settings_section(
                'inmovilla_connector_credentials_section',
                __('Credenciales de Inmovilla', 'inmovilla-connector'),
                '__return_false',
                'inmovilla-connector'
            );

            add_settings_field(
                'agency',
                __('Número de agencia', 'inmovilla-connector'),
                array($this, 'render_text_field'),
                'inmovilla-connector',
                'inmovilla_connector_credentials_section',
                array(
                    'label_for'   => 'inmovilla_connector_agency',
                    'name'        => 'agency',
                    'type'        => 'text',
                    'required'    => true,
                    'description' => __('Proporcionado por Inmovilla.', 'inmovilla-connector'),
                )
            );

            add_settings_field(
                'user',
                __('Usuario', 'inmovilla-connector'),
                array($this, 'render_text_field'),
                'inmovilla-connector',
                'inmovilla_connector_credentials_section',
                array(
                    'label_for'   => 'inmovilla_connector_user',
                    'name'        => 'user',
                    'type'        => 'text',
                    'required'    => false,
                    'description' => __('Si tu API requiere usuario además de contraseña.', 'inmovilla-connector'),
                )
            );

            add_settings_field(
                'password',
                __('Contraseña', 'inmovilla-connector'),
                array($this, 'render_text_field'),
                'inmovilla-connector',
                'inmovilla_connector_credentials_section',
                array(
                    'label_for'   => 'inmovilla_connector_password',
                    'name'        => 'password',
                    'type'        => 'password',
                    'required'    => true,
                    'description' => __('Contraseña facilitada por Inmovilla.', 'inmovilla-connector'),
                )
            );

            add_settings_field(
                'language',
                __('Idioma (ID numérico)', 'inmovilla-connector'),
                array($this, 'render_text_field'),
                'inmovilla-connector',
                'inmovilla_connector_credentials_section',
                array(
                    'label_for'   => 'inmovilla_connector_language',
                    'name'        => 'language',
                    'type'        => 'number',
                    'required'    => true,
                    'description' => __('Normalmente 1 para español.', 'inmovilla-connector'),
                )
            );

            add_settings_field(
                'suffix',
                __('Sufijo opcional de agencia', 'inmovilla-connector'),
                array($this, 'render_text_field'),
                'inmovilla-connector',
                'inmovilla_connector_credentials_section',
                array(
                    'label_for'   => 'inmovilla_connector_suffix',
                    'name'        => 'suffix',
                    'type'        => 'text',
                    'required'    => false,
                    'description' => __('Úsalo únicamente si Inmovilla te lo ha indicado (por ejemplo _84).', 'inmovilla-connector'),
                )
            );
        }

        /**
         * Renderiza un campo de texto genérico.
         */
        public function render_text_field(array $args): void
        {
            $options = $this->get_options();
            $name = $args['name'];
            $type = $args['type'] ?? 'text';
            $value = $options[$name] ?? '';
            $id = $args['label_for'];
            $required = !empty($args['required']);
            $description = $args['description'] ?? '';

            printf(
                '<input type="%1$s" id="%2$s" name="%3$s[%4$s]" value="%5$s" class="regular-text" %6$s />',
                esc_attr($type),
                esc_attr($id),
                esc_attr(self::OPTION_KEY),
                esc_attr($name),
                esc_attr($value),
                $required ? 'required' : ''
            );

            if ($description !== '') {
                printf('<p class="description">%s</p>', esc_html($description));
            }
        }

        /**
         * Crea la página de opciones dentro del menú de Ajustes.
         */
        public function register_settings_page(): void
        {
            add_options_page(
                __('Inmovilla', 'inmovilla-connector'),
                __('Inmovilla', 'inmovilla-connector'),
                'manage_options',
                'inmovilla-connector',
                array($this, 'render_settings_page')
            );
        }

        /**
         * Muestra el formulario de ajustes.
         */
        public function render_settings_page(): void
        {
            if (!current_user_can('manage_options')) {
                return;
            }
            ?>
            <div class="wrap">
                <h1><?php esc_html_e('Conector Inmovilla', 'inmovilla-connector'); ?></h1>
                <form action="options.php" method="post">
                    <?php
                    settings_fields('inmovilla_connector_options_group');
                    do_settings_sections('inmovilla-connector');
                    submit_button();
                    ?>
                </form>
            </div>
            <?php
        }

        /**
         * Sanitiza las opciones recibidas desde el formulario.
         */
        public function sanitize_options($options): array
        {
            $options = is_array($options) ? $options : array();

            return array(
                'agency'   => isset($options['agency']) ? trim(sanitize_text_field($options['agency'])) : '',
                'user'     => isset($options['user']) ? trim(sanitize_text_field($options['user'])) : '',
                'password' => isset($options['password']) ? sanitize_text_field($options['password']) : '',
                'language' => isset($options['language']) ? (int) $options['language'] : self::DEFAULT_LANGUAGE,
                'suffix'   => isset($options['suffix']) ? trim(sanitize_text_field($options['suffix'])) : '',
            );
        }

        /**
         * Registra las rutas REST que expondrán los datos a JetEngine.
         */
        public function register_rest_routes(): void
        {
            register_rest_route(
                'inmovilla/v1',
                '/properties',
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array($this, 'rest_get_properties'),
                    'permission_callback' => '__return_true',
                    'args'                => array(
                        'type' => array(
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'offset' => array(
                            'required'          => false,
                            'sanitize_callback' => 'absint',
                        ),
                        'limit' => array(
                            'required'          => false,
                            'sanitize_callback' => 'absint',
                        ),
                        'where' => array(
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'order' => array(
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'language' => array(
                            'required'          => false,
                            'sanitize_callback' => 'absint',
                        ),
                    ),
                )
            );

            register_rest_route(
                'inmovilla/v1',
                '/property/(?P<id>\d+)',
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array($this, 'rest_get_property'),
                    'permission_callback' => '__return_true',
                    'args'                => array(
                        'id' => array(
                            'required'          => true,
                            'sanitize_callback' => 'absint',
                        ),
                        'language' => array(
                            'required'          => false,
                            'sanitize_callback' => 'absint',
                        ),
                    ),
                )
            );
        }

        /**
         * Callback del endpoint /properties.
         */
        public function rest_get_properties(\WP_REST_Request $request)
        {
            $credentials = $this->get_credentials();
            if (is_wp_error($credentials)) {
                return $credentials;
            }

            $type = $request->get_param('type') ?: 'destacados';
            $offset = max(1, (int) ($request->get_param('offset') ?? 1));
            $limit = (int) ($request->get_param('limit') ?? 20);
            $limit = max(1, min($limit, 100));
            $where = $request->get_param('where') ?? '';
            $order = $request->get_param('order') ?? '';
            $language = (int) ($request->get_param('language') ?? $credentials['language']);

            $response = $this->perform_request(
                array(
                    array(
                        'type'   => $type,
                        'offset' => $offset,
                        'limit'  => $limit,
                        'where'  => $where,
                        'order'  => $order,
                    ),
                ),
                $credentials,
                $language
            );

            if (is_wp_error($response)) {
                return $response;
            }

            $data = json_decode($response, true);
            if (JSON_ERROR_NONE !== json_last_error()) {
                return new \WP_Error(
                    'inmovilla_invalid_json',
                    __('La respuesta de la API no es un JSON válido.', 'inmovilla-connector'),
                    array('status' => 502)
                );
            }

            if (isset($data['error']) && '' !== $data['error']) {
                return new \WP_Error(
                    'inmovilla_remote_error',
                    sprintf(__('La API devolvió un error: %s', 'inmovilla-connector'), $data['error']),
                    array('status' => 502, 'data' => $data)
                );
            }

            $data = apply_filters('inmovilla_connector/rest/properties_data', $data, $request);

            return rest_ensure_response(
                array(
                    'meta' => array(
                        'type'     => $type,
                        'offset'   => $offset,
                        'limit'    => $limit,
                        'where'    => $where,
                        'order'    => $order,
                        'language' => $language,
                    ),
                    'data' => $data,
                )
            );
        }

        /**
         * Callback del endpoint /property/{id}.
         */
        public function rest_get_property(\WP_REST_Request $request)
        {
            $credentials = $this->get_credentials();
            if (is_wp_error($credentials)) {
                return $credentials;
            }

            $propertyId = (int) $request['id'];
            $language = (int) ($request->get_param('language') ?? $credentials['language']);

            $response = $this->perform_request(
                array(
                    array(
                        'type'   => 'ficha',
                        'offset' => 1,
                        'limit'  => 1,
                        'where'  => sprintf('ofertas.cod_ofer=%d', $propertyId),
                        'order'  => '',
                    ),
                ),
                $credentials,
                $language
            );

            if (is_wp_error($response)) {
                return $response;
            }

            $data = json_decode($response, true);
            if (JSON_ERROR_NONE !== json_last_error()) {
                return new \WP_Error(
                    'inmovilla_invalid_json',
                    __('La respuesta de la API no es un JSON válido.', 'inmovilla-connector'),
                    array('status' => 502)
                );
            }

            if (isset($data['error']) && '' !== $data['error']) {
                return new \WP_Error(
                    'inmovilla_remote_error',
                    sprintf(__('La API devolvió un error: %s', 'inmovilla-connector'), $data['error']),
                    array('status' => 502, 'data' => $data)
                );
            }

            $data = apply_filters('inmovilla_connector/rest/property_data', $data, $request);

            return rest_ensure_response(
                array(
                    'meta' => array(
                        'id'       => $propertyId,
                        'language' => $language,
                    ),
                    'data' => $data,
                )
            );
        }

        /**
         * Ejecuta las peticiones contra la API y devuelve la respuesta sin procesar.
         */
        private function perform_request(array $requests, array $credentials, int $language)
        {
            inmovilla_reset_queue();

            foreach ($requests as $request) {
                Procesos(
                    $request['type'] ?? '',
                    $request['offset'] ?? 1,
                    $request['limit'] ?? 20,
                    $request['where'] ?? '',
                    $request['order'] ?? ''
                );
            }

            $GLOBALS['addnumagencia'] = $credentials['suffix'] ?? '';

            $response = PedirDatos(
                $credentials['agency'],
                $credentials['user'],
                $credentials['password'],
                $language,
                1
            );

            if (empty($response)) {
                return new \WP_Error(
                    'inmovilla_empty_response',
                    __('La API de Inmovilla no devolvió resultados.', 'inmovilla-connector'),
                    array('status' => 502)
                );
            }

            return $response;
        }

        /**
         * Recupera las credenciales almacenadas o devuelve un error en caso necesario.
         */
        private function get_credentials()
        {
            $options = $this->get_options();

            if (empty($options['agency']) || empty($options['password'])) {
                return new \WP_Error(
                    'inmovilla_missing_credentials',
                    __('Configura el número de agencia y la contraseña en Ajustes → Inmovilla.', 'inmovilla-connector'),
                    array('status' => 400)
                );
            }

            if (!isset($options['language']) || 0 === (int) $options['language']) {
                $options['language'] = self::DEFAULT_LANGUAGE;
            }

            return $options;
        }

        /**
         * Obtiene las opciones actuales almacenadas en la base de datos.
         */
        private function get_options(): array
        {
            $defaults = array(
                'agency' => '',
                'user' => '',
                'password' => '',
                'language' => self::DEFAULT_LANGUAGE,
                'suffix' => '',
            );

            $options = get_option(self::OPTION_KEY, array());

            if (!is_array($options)) {
                $options = array();
            }

            return wp_parse_args($options, $defaults);
        }
    }

    Inmovilla_Connector::init();
}
