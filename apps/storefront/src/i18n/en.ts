export const messages: Record<string, (params?: Record<string, unknown>) => string> = {
    'app.title': () => 'Store',
    'app.brand': () => 'Online Store',

    'nav.home': () => 'Home',
    'nav.products': () => 'Products',
    'nav.categories': () => 'Categories',
    'nav.cart': () => 'Cart',

    'home.hero.title': () => 'Welcome to Our Store',
    'home.hero.subtitle': () => 'Quality products with fast delivery',
    'home.featured': () => 'Featured Products',
    'home.view_all': () => 'View All',

    'product.list.title': () => 'Products',
    'product.list.empty': () => 'No products found.',
    'product.detail.add_to_cart': () => 'Add to Cart',
    'product.detail.description': () => 'Description',
    'product.detail.variants': () => 'Variants',
    'product.detail.sku': () => 'SKU',
    'product.detail.price': () => 'Price',
    'product.detail.stock': () => 'Stock',
    'product.detail.select_variant': () => 'Select Variant',

    'category.list.title': () => 'Categories',
    'category.list.empty': () => 'No categories found.',

    'common.loading': () => 'Loading...',
    'common.error': () => 'Something went wrong. Please try again.',
    'common.not_found': () => 'Not found.',

    'status.active': () => 'Active',
    'status.draft': () => 'Draft',
    'status.archived': () => 'Archived',
    'status.in_stock': () => 'In stock',
    'status.out_of_stock': () => 'Out of stock',
    'status.visibility.public': () => 'Public',
    'status.visibility.private': () => 'Private',
    'currency.toman': () => 'Toman',

    'footer.rights': () => 'All rights reserved.',
    'common.previous': () => 'Previous',
    'common.next': () => 'Next',
    'common.page': () => 'Page',
    'common.of': () => 'of',

    'auth.login.title': () => 'Sign In',
    'auth.login.submit': () => 'Sign In',
    'auth.login.loading': () => 'Signing in...',
    'auth.invalid_credentials': () => 'Invalid email or password.',
    'fields.email': () => 'Email',
    'fields.password': () => 'Password',
};