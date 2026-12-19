const { test, expect } = require( '@playwright/test' );

const noPhpErrors = async ( page ) => {
	const body = await page.content();
	expect( body ).not.toMatch( /Fatal error|critical error|Parse error|Warning:<\/b>|Deprecated:<\/b>|Notice:<\/b>/ );
};

test( 'product page shows the selector and links to the other product', async ( { page } ) => {
	await page.goto( '/?product=e2e-shirt-red' );
	await noPhpErrors( page );

	const selector = page.locator( '.wcboost-linked-variations' ).first();
	await expect( selector ).toBeVisible();
	await expect( selector.locator( '.wcboost-linked-variations__option.is-selected' ) ).toContainText( 'Red' );

	await selector.getByRole( 'link', { name: 'Blue' } ).click();

	await expect( page ).toHaveURL( /e2e-shirt-blue/ );
	await expect( page.getByRole( 'heading', { name: 'E2E Shirt Blue' } ) ).toBeVisible();
	await expect( page.locator( '.wcboost-linked-variations__option.is-selected' ).first() ).toContainText( 'Blue' );
	await noPhpErrors( page );
} );

test( 'admin group screens load', async ( { page } ) => {
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'password' );
	await page.click( '#wp-submit' );
	await expect( page ).toHaveURL( /wp-admin/ );

	await page.goto( '/wp-admin/edit.php?post_type=wcboost_lv_group' );
	await noPhpErrors( page );
	const row = page.getByRole( 'link', { name: 'E2E Shirts', exact: true } ).first();
	await expect( row ).toBeVisible();

	await row.click();
	await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
	await noPhpErrors( page );
} );
