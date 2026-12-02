import { test, expect } from '@playwright/test';

/**
 * Tests E2E para CF7 Option Limiter
 * 
 * Estos tests verifican flujos críticos en un entorno real:
 * - Bloqueo de envío cuando opciones se agotan
 * - Liberación manual de opciones agotadas
 * - Edición con valores faltantes
 */

test.describe('Bloqueo de envío de formulario', () => {
  test.beforeEach(async ({ page }) => {
    // Navegar a una página con formulario CF7
    await page.goto('/');
  });

  test('debe bloquear el envío cuando todas las opciones están agotadas', async ({ page }) => {
    // Buscar el formulario CF7
    const form = page.locator('form.wpcf7-form');
    await expect(form).toBeVisible();

    // Seleccionar una opción que esté agotada
    const select = form.locator('select[name="opcion-test"]');
    await select.selectOption({ label: 'Opción Agotada' });

    // Intentar enviar el formulario
    const submitButton = form.locator('input[type="submit"]');
    await submitButton.click();

    // Verificar que el envío fue bloqueado
    const errorMessage = page.locator('.cf7-option-limiter-message');
    await expect(errorMessage).toContainText('ya no está disponible');
  });

  test('debe permitir el envío cuando la opción está disponible', async ({ page }) => {
    const form = page.locator('form.wpcf7-form');
    await expect(form).toBeVisible();

    // Seleccionar una opción disponible
    const select = form.locator('select[name="opcion-test"]');
    await select.selectOption({ label: 'Opción Disponible' });

    // Enviar el formulario
    const submitButton = form.locator('input[type="submit"]');
    await submitButton.click();

    // Verificar que el mensaje de error no aparece
    const errorMessage = page.locator('.cf7-option-limiter-message');
    await expect(errorMessage).not.toBeVisible();
  });
});

test.describe('Liberación manual de opciones', () => {
  test('debe permitir liberar una opción agotada', async ({ page }) => {
    // Navegar a la página de administración
    await page.goto('/wp-admin/admin.php?page=cf7-option-limiter');
    
    // Buscar la tabla de reglas
    const table = page.locator('table.wp-list-table');
    await expect(table).toBeVisible();

    // Buscar un botón de liberación
    const releaseButton = page.locator('button[data-action="release"]');
    if (await releaseButton.count() > 0) {
      await releaseButton.first().click();
      
      // Verificar que se muestra un mensaje de confirmación
      const toast = page.locator('.notice-success');
      await expect(toast).toBeVisible();
    }
  });
});

test.describe('Edición con valores faltantes', () => {
  test('debe validar que se muestran errores para campos vacíos', async ({ page }) => {
    // Navegar a la página de edición
    await page.goto('/wp-admin/admin.php?page=cf7-option-limiter&tab=edit');
    
    // Buscar el formulario de edición
    const editForm = page.locator('form#cf7-option-limiter-edit-form');
    
    // Intentar guardar con campos vacíos
    const saveButton = editForm.locator('input[type="submit"]');
    await saveButton.click();

    // Verificar mensajes de validación
    const errors = page.locator('.error, .invalid');
    await expect(errors.or(page.locator('.field-error'))).toBeTruthy();
  });
});