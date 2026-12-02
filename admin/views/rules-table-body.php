<?php
/**
 * Partial: cuerpo de la tabla de reglas (tbody).
 *
 * Se renderiza tanto en la carga inicial de la página (render_page) como en las
 * respuestas AJAX de filtrado/paginación (ajax_fetch_rules). Las variables
 * $rules, $forms y $redirect_to se esperan definidas en el ámbito que incluye este archivo.
 */
?>
<?php if ( empty( $rules ) ) : ?>
    <tr class="cf7-ol-empty-row"> <!-- Fila única que indica ausencia de datos y se identifica para poder eliminarla dinámicamente cuando se cree la primera regla. -->
        <td colspan="9"><?php echo esc_html__( 'Aún no se han configurado límites para los criterios seleccionados.', 'cf7-option-limiter' ); ?></td> <!-- Mensaje informativo cuando no hay resultados en el filtro aplicado. -->
    </tr>
<?php else : ?>
    <?php foreach ( $rules as $rule ) : ?>
        <tr data-rule-id="<?php echo esc_attr( $rule['id'] ); ?>"> <!-- Fila individual de la tabla identificada por el ID de la regla para permitir actualizaciones dinámicas desde JavaScript. -->
            <td><?php echo esc_html( CF7_OptionLimiter_Admin::get_form_title( $rule['form_id'], $forms ) ); ?></td> <!-- Muestra el título del formulario según la lista disponible. -->
            <td><?php echo esc_html( $rule['field_name'] ); ?></td> <!-- Muestra el nombre del campo. -->
            <td><?php echo esc_html( $rule['option_value'] ); ?></td> <!-- Muestra el valor de la opción. -->
            <td><?php echo esc_html( $rule['hide_exhausted'] ? __( 'Sí', 'cf7-option-limiter' ) : __( 'No', 'cf7-option-limiter' ) ); ?></td> <!-- Indica si la opción se ocultará al agotarse. -->
            <td><?php echo esc_html( $rule['max_count'] ); ?></td> <!-- Indica el máximo permitido. -->
            <td><?php echo esc_html( $rule['current_count'] ); ?></td> <!-- Indica el contador actual. -->
            <td><?php echo esc_html( CF7_OptionLimiter_Admin::get_period_label( $rule['limit_period'] ) ); ?></td> <!-- Traduce el periodo configurado. -->
            <td><?php echo esc_html( $rule['custom_message'] ); ?></td> <!-- Muestra el mensaje personalizado si existe. -->
            <td> <!-- Columna de acciones. -->
                <?php
                $edit_url = add_query_arg( // Calcula la URL del editor de Contact Form 7 con la pestaña del limitador activa.
                    array(
                        'page'        => 'wpcf7', // Slug del menú principal de Contact Form 7.
                        'post'        => (int) $rule['form_id'], // Identificador del formulario asociado a la regla.
                        'active-tab'  => 'cf7-option-limiter', // Solicita mostrar la pestaña del limitador inmediatamente.
                        'cf7_ol_rule' => (int) $rule['id'], // Identificador de la regla que se desea editar dentro del editor.
                    ),
                    admin_url( 'admin.php' ) // Base del área de administración de WordPress.
                );
                $edit_label = esc_attr__( 'Editar límite en el formulario de Contact Form 7', 'cf7-option-limiter' ); // Traduce el texto descriptivo del icono de edición.
                ?>
                <a class="button cf7-option-limiter-action-button" href="<?php echo esc_url( $edit_url ); ?>" title="<?php echo $edit_label; ?>" aria-label="<?php echo $edit_label; ?>"> <!-- Enlace icónico que abre la regla en el editor original. -->
                    <span class="dashicons dashicons-edit"></span> <!-- Icono visual de edición proporcionado por Dashicons. -->
                    <span class="screen-reader-text"><?php echo esc_html( $edit_label ); ?></span> <!-- Texto descriptivo exclusivo para lector de pantalla. -->
                </a>
                <?php echo CF7_OptionLimiter_Admin::render_release_form( $rule, $redirect_to ); // Inserta el formulario encapsulado que libera manualmente un uso manteniendo el mismo formato en todas las filas. ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cf7-option-limiter-inline-form"> <!-- Formulario para eliminar la regla. -->
                    <?php wp_nonce_field( 'cf7_option_limiter_delete', 'cf7_option_limiter_delete_nonce' ); ?> <!-- Nonce de seguridad para el borrado. -->
                    <input type="hidden" name="action" value="cf7_option_limiter_delete" /> <!-- Acción admin-post correspondiente. -->
                    <input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>" /> <!-- Identificador de la regla a eliminar. -->
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>" /> <!-- Redirección de retorno tras eliminar la regla conservando filtros. -->
                    <?php $delete_label = esc_attr__( 'Eliminar definitivamente esta regla', 'cf7-option-limiter' ); // Traduce la descripción del botón de borrado para utilizarla en atributos accesibles. ?>
                    <button type="submit" class="button button-secondary cf7-option-limiter-action-button" title="<?php echo $delete_label; ?>" aria-label="<?php echo $delete_label; ?>" onclick="return confirm('<?php echo esc_js( __( '¿Seguro que deseas eliminar esta regla?', 'cf7-option-limiter' ) ); ?>');"> <!-- Botón que inicia la eliminación tras confirmación. -->
                        <span class="dashicons dashicons-trash"></span> <!-- Icono de papelera que identifica la acción destructiva. -->
                        <span class="screen-reader-text"><?php echo esc_html( $delete_label ); ?></span> <!-- Texto accesible que describe la acción al lector de pantalla. -->
                    </button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
<?php endif; ?>
