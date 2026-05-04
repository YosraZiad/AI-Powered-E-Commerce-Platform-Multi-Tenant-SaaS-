import './bootstrap';

const STORAGE_KEYS = {
	tenant: 'ecom_tenant_subdomain',
	token: 'ecom_api_token',
	user: 'ecom_user',
};

const appRoot = document.querySelector('#app');

const state = {
	tenant: localStorage.getItem(STORAGE_KEYS.tenant) || 'tenant-a',
	token: localStorage.getItem(STORAGE_KEYS.token) || '',
	user: safeParse(localStorage.getItem(STORAGE_KEYS.user)),
	products: [],
	orders: [],
	categories: [],
	cart: null,
	productFilters: {
		search: '',
		status: '',
		sortBy: 'created_at',
		sortDir: 'desc',
	},
	orderFilters: {
		status: '',
		paymentStatus: '',
		fromDate: '',
		toDate: '',
		sortBy: 'created_at',
		sortDir: 'desc',
	},
	categoryFilters: {
		search: '',
	},
	productsMeta: {
		currentPage: 1,
		lastPage: 1,
		total: 0,
		perPage: 8,
	},
	ordersMeta: {
		currentPage: 1,
		lastPage: 1,
		total: 0,
		perPage: 8,
	},
	categoriesMeta: {
		currentPage: 1,
		lastPage: 1,
		total: 0,
		perPage: 8,
	},
	orderSummary: {
		totalOrders: 0,
		totalRevenue: 0,
		avgOrderValue: 0,
		uniqueCustomers: 0,
		kpis: {
			today: { orders: 0, revenue: 0 },
			last7: { orders: 0, revenue: 0 },
			last30: { orders: 0, revenue: 0 },
		},
		trend: [],
		periodComparison: {
			last7: {
				ordersGrowthPct: 0,
				revenueGrowthPct: 0,
			},
			last30: {
				ordersGrowthPct: 0,
				revenueGrowthPct: 0,
			},
		},
	},
	trendMetric: 'revenue',
	selectedProduct: null,
	shipping: {
		country: 'EG',
		city: 'Cairo',
		street: 'Main Street',
	},
	loading: false,
	ordersLoading: false,
	cartLoading: false,
	categoriesLoading: false,
	error: '',
	message: '',
};

render();
bindEvents();
void initializeSession();

async function initializeSession() {
	if (!state.token) {
		return;
	}

	try {
		const response = await apiGet('/api/auth/me', true);
		state.user = response.data.data.user;
		persistSession();
		await loadProducts();
		await loadCart();
		await loadOrders();
		if (state.user?.role === 'admin') {
			await loadCategories();
		}
	} catch {
		await logout(false);
	}
}

function safeParse(value) {
	if (!value) {
		return null;
	}

	try {
		return JSON.parse(value);
	} catch {
		return null;
	}
}

function withTenantHeaders(extra = {}) {
	return {
		...extra,
		'X-Tenant-Subdomain': state.tenant,
	};
}

function withAuthHeaders(extra = {}) {
	if (!state.token) {
		return withTenantHeaders(extra);
	}

	return withTenantHeaders({
		...extra,
		Authorization: `Bearer ${state.token}`,
	});
}

async function apiGet(url, withAuth = false) {
	return window.axios.get(url, {
		headers: withAuth ? withAuthHeaders() : withTenantHeaders(),
	});
}

async function apiGetText(url, withAuth = false) {
	return window.axios.get(url, {
		headers: withAuth ? withAuthHeaders() : withTenantHeaders(),
		responseType: 'text',
	});
}

async function apiPost(url, payload, withAuth = false) {
	return window.axios.post(url, payload, {
		headers: withAuth ? withAuthHeaders() : withTenantHeaders(),
	});
}

async function apiPatch(url, payload, withAuth = false) {
	return window.axios.patch(url, payload, {
		headers: withAuth ? withAuthHeaders() : withTenantHeaders(),
	});
}

async function apiDelete(url, withAuth = false) {
	return window.axios.delete(url, {
		headers: withAuth ? withAuthHeaders() : withTenantHeaders(),
	});
}

function setMessage(message = '', error = '') {
	state.message = message;
	state.error = error;
	renderStatus();
}

function persistSession() {
	localStorage.setItem(STORAGE_KEYS.tenant, state.tenant);

	if (state.token) {
		localStorage.setItem(STORAGE_KEYS.token, state.token);
	} else {
		localStorage.removeItem(STORAGE_KEYS.token);
	}

	if (state.user) {
		localStorage.setItem(STORAGE_KEYS.user, JSON.stringify(state.user));
	} else {
		localStorage.removeItem(STORAGE_KEYS.user);
	}
}

function bindEvents() {
	appRoot.addEventListener('submit', async (event) => {
		const form = event.target;

		if (form.matches('[data-form="login"]')) {
			event.preventDefault();
			await submitLogin(form);
			return;
		}

		if (form.matches('[data-form="register"]')) {
			event.preventDefault();
			await submitRegister(form);
			return;
		}

		if (form.matches('[data-form="checkout"]')) {
			event.preventDefault();
			await submitCheckout(form);
			return;
		}

		if (form.matches('[data-form="create-category"]')) {
			event.preventDefault();
			await submitCreateCategory(form);
			return;
		}

		if (form.matches('[data-form="create-product"]')) {
			event.preventDefault();
			await submitCreateProduct(form);
			return;
		}

		if (form.matches('[data-form="product-filters"]')) {
			event.preventDefault();
			const formData = new FormData(form);
			state.productFilters.search = String(formData.get('search') || '').trim();
			state.productFilters.status = String(formData.get('status') || '').trim();
			state.productFilters.sortBy = String(formData.get('sort_by') || 'created_at').trim() || 'created_at';
			state.productFilters.sortDir = String(formData.get('sort_dir') || 'desc').trim() || 'desc';
			await loadProducts(1);
			return;
		}

		if (form.matches('[data-form="order-filters"]')) {
			event.preventDefault();
			const formData = new FormData(form);
			state.orderFilters.status = String(formData.get('status') || '').trim();
			state.orderFilters.paymentStatus = String(formData.get('payment_status') || '').trim();
			state.orderFilters.fromDate = String(formData.get('from_date') || '').trim();
			state.orderFilters.toDate = String(formData.get('to_date') || '').trim();
			state.orderFilters.sortBy = String(formData.get('sort_by') || 'created_at').trim() || 'created_at';
			state.orderFilters.sortDir = String(formData.get('sort_dir') || 'desc').trim() || 'desc';
			await loadOrders(1);
			return;
		}

		if (form.matches('[data-form="category-filters"]')) {
			event.preventDefault();
			const formData = new FormData(form);
			state.categoryFilters.search = String(formData.get('search') || '').trim();
			await loadCategories(1);
		}
	});

	appRoot.addEventListener('click', async (event) => {
		const action = event.target.closest('[data-action]');
		if (!action) {
			return;
		}

		const actionName = action.getAttribute('data-action');

		if (actionName === 'logout') {
			await logout();
			return;
		}

		if (actionName === 'load-products') {
			await loadProducts();
			return;
		}

		if (actionName === 'load-cart') {
			await loadCart();
			return;
		}

		if (actionName === 'load-orders') {
			await loadOrders();
			return;
		}

		if (actionName === 'load-categories') {
			await loadCategories();
			return;
		}

		if (actionName === 'clear-category-filters') {
			state.categoryFilters.search = '';
			await loadCategories(1);
			return;
		}

		if (actionName === 'categories-prev-page') {
			if (state.categoriesMeta.currentPage > 1) {
				await loadCategories(state.categoriesMeta.currentPage - 1);
			}
			return;
		}

		if (actionName === 'categories-next-page') {
			if (state.categoriesMeta.currentPage < state.categoriesMeta.lastPage) {
				await loadCategories(state.categoriesMeta.currentPage + 1);
			}
			return;
		}

		if (actionName === 'add-to-cart') {
			const productId = Number(action.getAttribute('data-product-id') || 0);
			if (productId > 0) {
				await addToCart(productId, 1);
			}
			return;
		}

		if (actionName === 'inc-item' || actionName === 'dec-item') {
			const itemId = Number(action.getAttribute('data-item-id') || 0);
			const quantity = Number(action.getAttribute('data-quantity') || 0);
			if (itemId > 0 && quantity > 0) {
				const nextQuantity = actionName === 'inc-item' ? quantity + 1 : quantity - 1;
				if (nextQuantity < 1) {
					await removeCartItem(itemId);
				} else {
					await updateCartItem(itemId, nextQuantity);
				}
			}
			return;
		}

		if (actionName === 'remove-item') {
			const itemId = Number(action.getAttribute('data-item-id') || 0);
			if (itemId > 0) {
				await removeCartItem(itemId);
			}
			return;
		}

		if (actionName === 'clear-product-filters') {
			state.productFilters.search = '';
			state.productFilters.status = '';
			state.productFilters.sortBy = 'created_at';
			state.productFilters.sortDir = 'desc';
			await loadProducts(1);
			return;
		}

		if (actionName === 'products-prev-page') {
			if (state.productsMeta.currentPage > 1) {
				await loadProducts(state.productsMeta.currentPage - 1);
			}
			return;
		}

		if (actionName === 'products-next-page') {
			if (state.productsMeta.currentPage < state.productsMeta.lastPage) {
				await loadProducts(state.productsMeta.currentPage + 1);
			}
			return;
		}

		if (actionName === 'clear-order-filters') {
			state.orderFilters.status = '';
			state.orderFilters.paymentStatus = '';
			state.orderFilters.fromDate = '';
			state.orderFilters.toDate = '';
			state.orderFilters.sortBy = 'created_at';
			state.orderFilters.sortDir = 'desc';
			await loadOrders(1);
			return;
		}

		if (actionName === 'export-orders-csv') {
			await exportOrdersCsv();
			return;
		}

		if (actionName === 'trend-revenue') {
			state.trendMetric = 'revenue';
			renderInsights();
			return;
		}

		if (actionName === 'trend-orders') {
			state.trendMetric = 'orders';
			renderInsights();
			return;
		}

		if (actionName === 'orders-prev-page') {
			if (state.ordersMeta.currentPage > 1) {
				await loadOrders(state.ordersMeta.currentPage - 1);
			}
			return;
		}

		if (actionName === 'orders-next-page') {
			if (state.ordersMeta.currentPage < state.ordersMeta.lastPage) {
				await loadOrders(state.ordersMeta.currentPage + 1);
			}
			return;
		}

		if (actionName === 'show-product-details') {
			const productId = Number(action.getAttribute('data-product-id') || 0);
			if (productId > 0) {
				const response = await apiGet(`/api/products/${productId}`, false);
				state.selectedProduct = response.data.data;
				renderProducts();
			}
			return;
		}

		if (actionName === 'hide-product-details') {
			state.selectedProduct = null;
			renderProducts();
			return;
		}

		if (actionName === 'update-order-status') {
			const orderId = Number(action.getAttribute('data-order-id') || 0);
			const statusSelect = document.querySelector(`#order-status-${orderId}`);
			const paymentStatusSelect = document.querySelector(`#order-payment-status-${orderId}`);
			if (!orderId || !statusSelect || !paymentStatusSelect) {
				return;
			}

			await updateOrderStatus(orderId, statusSelect.value, paymentStatusSelect.value);
		}
	});
}

async function submitLogin(form) {
	const formData = new FormData(form);
	const tenant = String(formData.get('tenant') || '').trim();
	const email = String(formData.get('email') || '').trim();
	const password = String(formData.get('password') || '').trim();

	if (!tenant || !email || !password) {
		setMessage('', 'All login fields are required.');
		return;
	}

	state.tenant = tenant;
	persistSession();

	try {
		setMessage('Signing in...');
		const response = await apiPost('/api/auth/login', { email, password }, false);
		state.token = response.data.data.token;
		state.user = response.data.data.user;
		persistSession();
		setMessage(`Welcome ${state.user.name}. Session is ready.`);
		renderSession();
		await loadProducts();
		await loadCart();
		await loadOrders();
		if (state.user.role === 'admin') {
			await loadCategories();
		}
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function submitRegister(form) {
	const formData = new FormData(form);
	const tenant = String(formData.get('tenant') || '').trim();
	const name = String(formData.get('name') || '').trim();
	const email = String(formData.get('email') || '').trim();
	const password = String(formData.get('password') || '').trim();
	const role = String(formData.get('role') || 'customer').trim();

	if (!tenant || !name || !email || !password) {
		setMessage('', 'All register fields are required.');
		return;
	}

	state.tenant = tenant;
	persistSession();

	try {
		setMessage('Creating account...');
		const response = await apiPost('/api/auth/register', { name, email, password, role }, false);
		state.token = response.data.data.token;
		state.user = response.data.data.user;
		persistSession();
		setMessage(`Account created for ${state.user.name}.`);
		renderSession();
		await loadProducts();
		await loadCart();
		await loadOrders();
		if (state.user.role === 'admin') {
			await loadCategories();
		}
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function submitCheckout(form) {
	if (!state.user || !state.token) {
		setMessage('', 'Please login first.');
		return;
	}

	const formData = new FormData(form);
	state.shipping.country = String(formData.get('country') || '').trim();
	state.shipping.city = String(formData.get('city') || '').trim();
	state.shipping.street = String(formData.get('street') || '').trim();

	try {
		setMessage('Placing order...');
		await apiPost('/api/orders/checkout', {
			shipping_address: {
				country: state.shipping.country,
				city: state.shipping.city,
				street: state.shipping.street,
			},
		}, true);
		setMessage('Order placed successfully. Cart is now empty.');
		await loadCart();
		await loadOrders();
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function submitCreateCategory(form) {
	if (!state.user || state.user.role !== 'admin') {
		setMessage('', 'Admin role required for category creation.');
		return;
	}

	const formData = new FormData(form);
	const name = String(formData.get('name') || '').trim();
	if (!name) {
		setMessage('', 'Category name is required.');
		return;
	}

	try {
		setMessage('Creating category...');
		await apiPost('/api/categories', { name }, true);
		setMessage('Category created successfully.');
		form.reset();
		await loadCategories();
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function submitCreateProduct(form) {
	if (!state.user || state.user.role !== 'admin') {
		setMessage('', 'Admin role required for product creation.');
		return;
	}

	const formData = new FormData(form);
	const name = String(formData.get('name') || '').trim();
	const price = Number(formData.get('price') || 0);
	const stock = Number(formData.get('stock') || 0);
	const categoryIdRaw = String(formData.get('category_id') || '').trim();

	if (!name || Number.isNaN(price) || price < 0) {
		setMessage('', 'Valid product name and price are required.');
		return;
	}

	const payload = {
		name,
		price,
		stock,
	};

	if (categoryIdRaw) {
		payload.category_id = Number(categoryIdRaw);
	}

	try {
		setMessage('Creating product...');
		await apiPost('/api/products', payload, true);
		setMessage('Product created successfully.');
		form.reset();
		await loadProducts();
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function logout(showMessage = true) {
	try {
		if (state.token) {
			await apiPost('/api/auth/logout', {}, true);
		}
	} catch {
		// Ignore token errors and clear local session anyway.
	}

	state.token = '';
	state.user = null;
	state.products = [];
	state.orders = [];
	state.categories = [];
	state.cart = null;
	state.selectedProduct = null;
	state.productFilters.search = '';
	state.productFilters.status = '';
	state.productFilters.sortBy = 'created_at';
	state.productFilters.sortDir = 'desc';
	state.orderFilters.status = '';
	state.orderFilters.paymentStatus = '';
	state.orderFilters.fromDate = '';
	state.orderFilters.toDate = '';
	state.orderFilters.sortBy = 'created_at';
	state.orderFilters.sortDir = 'desc';
	state.categoryFilters.search = '';
	state.productsMeta.currentPage = 1;
	state.productsMeta.lastPage = 1;
	state.productsMeta.total = 0;
	state.ordersMeta.currentPage = 1;
	state.ordersMeta.lastPage = 1;
	state.ordersMeta.total = 0;
	state.categoriesMeta.currentPage = 1;
	state.categoriesMeta.lastPage = 1;
	state.categoriesMeta.total = 0;
	state.orderSummary.totalOrders = 0;
	state.orderSummary.totalRevenue = 0;
	state.orderSummary.avgOrderValue = 0;
	state.orderSummary.uniqueCustomers = 0;
	state.orderSummary.kpis.today.orders = 0;
	state.orderSummary.kpis.today.revenue = 0;
	state.orderSummary.kpis.last7.orders = 0;
	state.orderSummary.kpis.last7.revenue = 0;
	state.orderSummary.kpis.last30.orders = 0;
	state.orderSummary.kpis.last30.revenue = 0;
	state.orderSummary.trend = [];
	state.orderSummary.periodComparison.last7.ordersGrowthPct = 0;
	state.orderSummary.periodComparison.last7.revenueGrowthPct = 0;
	state.orderSummary.periodComparison.last30.ordersGrowthPct = 0;
	state.orderSummary.periodComparison.last30.revenueGrowthPct = 0;
	state.trendMetric = 'revenue';
	persistSession();
	if (showMessage) {
		setMessage('Logged out.', '');
	}
	renderSession();
	renderProducts();
	renderOrders();
	renderCart();
	renderAdmin();
	renderInsights();
}

async function loadProducts(page = 1) {
	state.loading = true;
	renderProducts();

	try {
		const params = new URLSearchParams();
		params.set('page', String(page));
		params.set('per_page', String(state.productsMeta.perPage));
		if (state.productFilters.search) {
			params.set('search', state.productFilters.search);
		}
		if (state.productFilters.status) {
			params.set('status', state.productFilters.status);
		}
		params.set('sort_by', state.productFilters.sortBy);
		params.set('sort_dir', state.productFilters.sortDir);

		const query = params.toString();
		const response = await apiGet(`/api/products${query ? `?${query}` : ''}`, false);
		const payload = response.data.data;
		state.products = payload.data || [];
		state.productsMeta.currentPage = Number(payload.current_page || 1);
		state.productsMeta.lastPage = Number(payload.last_page || 1);
		state.productsMeta.total = Number(payload.total || 0);
		setMessage(`Loaded ${state.products.length} products for ${state.tenant}.`);
	} catch (error) {
		state.products = [];
		state.productsMeta.currentPage = 1;
		state.productsMeta.lastPage = 1;
		state.productsMeta.total = 0;
		setMessage('', normalizeError(error));
	} finally {
		state.loading = false;
		renderProducts();
		renderInsights();
	}
}

async function loadCart() {
	if (!state.user || !state.token) {
		state.cart = null;
		renderCart();
		renderInsights();
		return;
	}

	state.cartLoading = true;
	renderCart();

	try {
		const response = await apiGet('/api/carts/me', true);
		state.cart = response.data.data;
	} catch (error) {
		state.cart = null;
		setMessage('', normalizeError(error));
	} finally {
		state.cartLoading = false;
		renderCart();
		renderInsights();
	}
}

async function loadOrders(page = 1) {
	if (!state.user || !state.token) {
		state.orders = [];
		state.ordersMeta.currentPage = 1;
		state.ordersMeta.lastPage = 1;
		state.ordersMeta.total = 0;
		state.orderSummary.totalOrders = 0;
		state.orderSummary.totalRevenue = 0;
		state.orderSummary.avgOrderValue = 0;
		state.orderSummary.uniqueCustomers = 0;
		state.orderSummary.kpis.today.orders = 0;
		state.orderSummary.kpis.today.revenue = 0;
		state.orderSummary.kpis.last7.orders = 0;
		state.orderSummary.kpis.last7.revenue = 0;
		state.orderSummary.kpis.last30.orders = 0;
		state.orderSummary.kpis.last30.revenue = 0;
		state.orderSummary.trend = [];
		state.orderSummary.periodComparison.last7.ordersGrowthPct = 0;
		state.orderSummary.periodComparison.last7.revenueGrowthPct = 0;
		state.orderSummary.periodComparison.last30.ordersGrowthPct = 0;
		state.orderSummary.periodComparison.last30.revenueGrowthPct = 0;
		renderOrders();
		renderInsights();
		return;
	}

	state.ordersLoading = true;
	renderOrders();

	try {
		const params = buildOrderFilterParams();
		params.set('sort_by', state.orderFilters.sortBy);
		params.set('sort_dir', state.orderFilters.sortDir);
		params.set('page', String(page));
		params.set('per_page', String(state.ordersMeta.perPage));
		const response = await apiGet(`/api/orders?${params.toString()}`, true);
		const payload = response.data.data;
		state.orders = payload.data || [];
		state.ordersMeta.currentPage = Number(payload.current_page || 1);
		state.ordersMeta.lastPage = Number(payload.last_page || 1);
		state.ordersMeta.total = Number(payload.total || 0);

		const summaryParams = buildOrderFilterParams();
		summaryParams.set('trend_days', '14');
		const summaryResponse = await apiGet(`/api/orders/summary?${summaryParams.toString()}`, true);
		const summary = summaryResponse.data.data || {};
		state.orderSummary.totalOrders = Number(summary.total_orders || 0);
		state.orderSummary.totalRevenue = Number(summary.total_revenue || 0);
		state.orderSummary.avgOrderValue = Number(summary.avg_order_value || 0);
		state.orderSummary.uniqueCustomers = Number(summary.unique_customers || 0);
		state.orderSummary.kpis.today.orders = Number(summary.kpis?.today?.orders || 0);
		state.orderSummary.kpis.today.revenue = Number(summary.kpis?.today?.revenue || 0);
		state.orderSummary.kpis.last7.orders = Number(summary.kpis?.last_7_days?.orders || 0);
		state.orderSummary.kpis.last7.revenue = Number(summary.kpis?.last_7_days?.revenue || 0);
		state.orderSummary.kpis.last30.orders = Number(summary.kpis?.last_30_days?.orders || 0);
		state.orderSummary.kpis.last30.revenue = Number(summary.kpis?.last_30_days?.revenue || 0);
		state.orderSummary.trend = Array.isArray(summary.trend?.series) ? summary.trend.series : [];
		state.orderSummary.periodComparison.last7.ordersGrowthPct = Number(summary.period_comparison?.last_7_days?.orders_growth_pct || 0);
		state.orderSummary.periodComparison.last7.revenueGrowthPct = Number(summary.period_comparison?.last_7_days?.revenue_growth_pct || 0);
		state.orderSummary.periodComparison.last30.ordersGrowthPct = Number(summary.period_comparison?.last_30_days?.orders_growth_pct || 0);
		state.orderSummary.periodComparison.last30.revenueGrowthPct = Number(summary.period_comparison?.last_30_days?.revenue_growth_pct || 0);
	} catch (error) {
		state.orders = [];
		state.ordersMeta.currentPage = 1;
		state.ordersMeta.lastPage = 1;
		state.ordersMeta.total = 0;
		state.orderSummary.totalOrders = 0;
		state.orderSummary.totalRevenue = 0;
		state.orderSummary.avgOrderValue = 0;
		state.orderSummary.uniqueCustomers = 0;
		state.orderSummary.kpis.today.orders = 0;
		state.orderSummary.kpis.today.revenue = 0;
		state.orderSummary.kpis.last7.orders = 0;
		state.orderSummary.kpis.last7.revenue = 0;
		state.orderSummary.kpis.last30.orders = 0;
		state.orderSummary.kpis.last30.revenue = 0;
		state.orderSummary.trend = [];
		state.orderSummary.periodComparison.last7.ordersGrowthPct = 0;
		state.orderSummary.periodComparison.last7.revenueGrowthPct = 0;
		state.orderSummary.periodComparison.last30.ordersGrowthPct = 0;
		state.orderSummary.periodComparison.last30.revenueGrowthPct = 0;
		setMessage('', normalizeError(error));
	} finally {
		state.ordersLoading = false;
		renderOrders();
		renderInsights();
	}
}

async function exportOrdersCsv() {
	if (!state.user || !state.token) {
		setMessage('', 'Login required to export orders.');
		return;
	}

	try {
		const params = buildOrderFilterParams();
		params.set('sort_by', state.orderFilters.sortBy);
		params.set('sort_dir', state.orderFilters.sortDir);

		setMessage('Preparing CSV export...');
		const response = await apiGetText(`/api/orders/export?${params.toString()}`, true);
		const blob = new Blob([response.data], { type: 'text/csv;charset=utf-8;' });
		const downloadUrl = URL.createObjectURL(blob);
		const anchor = document.createElement('a');
		anchor.href = downloadUrl;
		anchor.download = `orders-${state.tenant}.csv`;
		document.body.appendChild(anchor);
		anchor.click();
		document.body.removeChild(anchor);
		URL.revokeObjectURL(downloadUrl);
		setMessage('Orders CSV exported.');
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

function buildOrderFilterParams() {
	const params = new URLSearchParams();
	if (state.orderFilters.status) {
		params.set('status', state.orderFilters.status);
	}
	if (state.orderFilters.paymentStatus) {
		params.set('payment_status', state.orderFilters.paymentStatus);
	}
	if (state.orderFilters.fromDate) {
		params.set('from_date', state.orderFilters.fromDate);
	}
	if (state.orderFilters.toDate) {
		params.set('to_date', state.orderFilters.toDate);
	}

	return params;
}

async function updateOrderStatus(orderId, status, paymentStatus) {
	if (!state.user || state.user.role !== 'admin') {
		setMessage('', 'Admin role required to update order status.');
		return;
	}

	try {
		setMessage(`Updating order #${orderId}...`);
		await apiPatch(`/api/orders/${orderId}/status`, {
			status,
			payment_status: paymentStatus,
		}, true);
		await loadOrders(state.ordersMeta.currentPage);
		setMessage('Order status updated.');
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function loadCategories(page = 1) {
	if (!state.user || !state.token || state.user.role !== 'admin') {
		state.categories = [];
		state.categoriesMeta.currentPage = 1;
		state.categoriesMeta.lastPage = 1;
		state.categoriesMeta.total = 0;
		renderAdmin();
		return;
	}

	state.categoriesLoading = true;
	renderAdmin();

	try {
		const params = new URLSearchParams();
		params.set('page', String(page));
		params.set('per_page', String(state.categoriesMeta.perPage));
		if (state.categoryFilters.search) {
			params.set('search', state.categoryFilters.search);
		}

		const response = await apiGet(`/api/categories?${params.toString()}`, false);
		const payload = response.data.data;
		state.categories = payload.data || [];
		state.categoriesMeta.currentPage = Number(payload.current_page || 1);
		state.categoriesMeta.lastPage = Number(payload.last_page || 1);
		state.categoriesMeta.total = Number(payload.total || 0);
	} catch (error) {
		state.categories = [];
		state.categoriesMeta.currentPage = 1;
		state.categoriesMeta.lastPage = 1;
		state.categoriesMeta.total = 0;
		setMessage('', normalizeError(error));
	} finally {
		state.categoriesLoading = false;
		renderAdmin();
	}
}

async function addToCart(productId, quantity) {
	if (!state.user || !state.token) {
		setMessage('', 'Login required before adding to cart.');
		return;
	}

	try {
		setMessage('Adding item to cart...');
		await apiPost('/api/carts/me/items', { product_id: productId, quantity }, true);
		await loadCart();
		setMessage('Item added to cart.');
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function updateCartItem(itemId, quantity) {
	try {
		await apiPatch(`/api/carts/me/items/${itemId}`, { quantity }, true);
		await loadCart();
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

async function removeCartItem(itemId) {
	try {
		await apiDelete(`/api/carts/me/items/${itemId}`, true);
		await loadCart();
	} catch (error) {
		setMessage('', normalizeError(error));
	}
}

function normalizeError(error) {
	const fallback = 'Unexpected API error. Please verify tenant and credentials.';
	const details = error?.response?.data?.errors;
	if (details && typeof details === 'object') {
		const firstField = Object.keys(details)[0];
		if (firstField && Array.isArray(details[firstField]) && details[firstField][0]) {
			return details[firstField][0];
		}
	}

	return error?.response?.data?.message || fallback;
}

function render() {
	appRoot.innerHTML = `
		<section class="shell">
			<div class="hero">
				<p class="chip">API Console</p>
				<h1>Tenant-Aware Commerce Control Room</h1>
				<p>Register/login, keep a tenant-scoped session, browse products, manage cart, and place checkout orders from one screen.</p>
			</div>

			<div class="grid">
				<article class="panel">
					<h2>Sign In</h2>
					<form data-form="login" class="stack">
						<label>Tenant Subdomain</label>
						<input name="tenant" placeholder="tenant-a" value="${escapeHtml(state.tenant)}" required>

						<label>Email</label>
						<input name="email" type="email" placeholder="admin@example.com" required>

						<label>Password</label>
						<input name="password" type="password" placeholder="********" required>

						<button type="submit">Login</button>
					</form>

					<hr class="sep">

					<h2>Create Account</h2>
					<form data-form="register" class="stack">
						<label>Tenant Subdomain</label>
						<input name="tenant" placeholder="tenant-a" value="${escapeHtml(state.tenant)}" required>

						<label>Name</label>
						<input name="name" placeholder="Store Manager" required>

						<label>Email</label>
						<input name="email" type="email" placeholder="manager@example.com" required>

						<label>Password</label>
						<input name="password" type="password" placeholder="********" required>

						<label>Role</label>
						<select name="role">
							<option value="customer">customer</option>
							<option value="admin">admin</option>
						</select>

						<button type="submit" class="secondary">Register</button>
					</form>
				</article>

				<article class="panel" id="session-panel"></article>
			</div>

			<article class="panel panel-wide" id="insights-panel"></article>

			<article class="panel panel-wide" id="products-panel"></article>
			<article class="panel panel-wide" id="orders-panel"></article>
			<article class="panel panel-wide" id="cart-panel"></article>
			<article class="panel panel-wide" id="admin-panel"></article>

			<article class="panel status" id="status-panel"></article>
		</section>
	`;

	renderSession();
	renderInsights();
	renderProducts();
	renderOrders();
	renderCart();
	renderAdmin();
	renderStatus();
}

function renderSession() {
	const panel = document.querySelector('#session-panel');
	if (!panel) {
		return;
	}

	if (!state.user || !state.token) {
		panel.innerHTML = `
			<h2>Session</h2>
			<p class="muted">No active session.</p>
			<p class="muted">After login, token and user info are stored in localStorage.</p>
		`;
		return;
	}

	panel.innerHTML = `
		<h2>Session</h2>
		<div class="stack compact">
			<p><strong>User:</strong> ${escapeHtml(state.user.name)} (${escapeHtml(state.user.role)})</p>
			<p><strong>Email:</strong> ${escapeHtml(state.user.email)}</p>
			<p><strong>Tenant:</strong> ${escapeHtml(state.tenant)}</p>
			<div class="row">
				<button data-action="load-products" type="button">Load Products</button>
				<button data-action="load-orders" type="button">Load Orders</button>
				<button data-action="load-cart" type="button" class="secondary">Load Cart</button>
				${state.user.role === 'admin' ? '<button data-action="load-categories" type="button" class="secondary">Load Categories</button>' : ''}
				<button data-action="logout" type="button" class="secondary">Logout</button>
			</div>
		</div>
	`;
}

function renderInsights() {
	const panel = document.querySelector('#insights-panel');
	if (!panel) {
		return;
	}

	if (!state.user || !state.token) {
		panel.innerHTML = `
			<h2>Quick Insights</h2>
			<p class="muted">Login to view tenant metrics.</p>
		`;
		return;
	}

	const cartItems = state.cart?.items?.length || 0;
	const trendChart = renderTrendChart(state.orderSummary.trend, state.trendMetric);
	const trendTitle = state.trendMetric === 'orders' ? 'Orders Trend (Last 14 Days)' : 'Revenue Trend (Last 14 Days)';
	const growth7 = state.trendMetric === 'orders'
		? state.orderSummary.periodComparison.last7.ordersGrowthPct
		: state.orderSummary.periodComparison.last7.revenueGrowthPct;
	const growth30 = state.trendMetric === 'orders'
		? state.orderSummary.periodComparison.last30.ordersGrowthPct
		: state.orderSummary.periodComparison.last30.revenueGrowthPct;

	panel.innerHTML = `
		<div class="row between">
			<h2>Quick Insights</h2>
			<p class="muted">Tenant: ${escapeHtml(state.tenant)}</p>
		</div>
		<div class="insights-grid">
			<div class="insight-card">
				<p class="muted">Products</p>
				<p class="insight-value">${escapeHtml(String(state.productsMeta.total))}</p>
			</div>
			<div class="insight-card">
				<p class="muted">Orders</p>
				<p class="insight-value">${escapeHtml(String(state.orderSummary.totalOrders))}</p>
			</div>
			<div class="insight-card">
				<p class="muted">Total Revenue</p>
				<p class="insight-value">$${state.orderSummary.totalRevenue.toFixed(2)}</p>
			</div>
			<div class="insight-card">
				<p class="muted">Avg Order Value</p>
				<p class="insight-value">$${state.orderSummary.avgOrderValue.toFixed(2)}</p>
			</div>
			<div class="insight-card">
				<p class="muted">Unique Customers</p>
				<p class="insight-value">${escapeHtml(String(state.orderSummary.uniqueCustomers))}</p>
			</div>
			<div class="insight-card">
				<p class="muted">Today Revenue</p>
				<p class="insight-value">$${state.orderSummary.kpis.today.revenue.toFixed(2)}</p>
			</div>
			<div class="insight-card">
				<p class="muted">7D Revenue</p>
				<p class="insight-value">$${state.orderSummary.kpis.last7.revenue.toFixed(2)}</p>
			</div>
			<div class="insight-card">
				<p class="muted">30D Revenue</p>
				<p class="insight-value">$${state.orderSummary.kpis.last30.revenue.toFixed(2)}</p>
			</div>
			<div class="insight-card">
				<p class="muted">Cart Items</p>
				<p class="insight-value">${escapeHtml(String(cartItems))}</p>
			</div>
			<div class="insight-card">
				<p class="muted">7D Growth</p>
				<p class="insight-value ${growth7 >= 0 ? 'growth-up' : 'growth-down'}">${formatGrowth(growth7)}</p>
			</div>
			<div class="insight-card">
				<p class="muted">30D Growth</p>
				<p class="insight-value ${growth30 >= 0 ? 'growth-up' : 'growth-down'}">${formatGrowth(growth30)}</p>
			</div>
		</div>
		<div class="trend-card">
			<div class="row between">
				<p class="muted">${trendTitle}</p>
				<div class="row">
					<button type="button" data-action="trend-revenue" class="secondary ${state.trendMetric === 'revenue' ? 'is-active' : ''}">Revenue</button>
					<button type="button" data-action="trend-orders" class="secondary ${state.trendMetric === 'orders' ? 'is-active' : ''}">Orders</button>
				</div>
			</div>
			${trendChart}
		</div>
	`;
}

function renderTrendChart(series, metric) {
	if (!Array.isArray(series) || series.length === 0) {
		return '<p class="muted">No trend data yet.</p>';
	}

	const valueKey = metric === 'orders' ? 'orders' : 'revenue';
	const maxValue = Math.max(...series.map((point) => Number(point[valueKey] || 0)), 1);
	const width = 560;
	const height = 160;
	const step = width / series.length;
	const barWidth = Math.max(6, step - 4);

	const bars = series
		.map((point, index) => {
			const value = Number(point[valueKey] || 0);
			const barHeight = Math.round((value / maxValue) * (height - 20));
			const x = Math.round(index * step + (step - barWidth) / 2);
			const y = height - barHeight;
			const label = escapeHtml(String(point.date || ''));
			const valueLabel = metric === 'orders' ? String(value) : `$${value.toFixed(2)}`;

			return `<g><title>${label}: ${valueLabel}</title><rect x="${x}" y="${y}" width="${barWidth}" height="${barHeight}" rx="4" ry="4"></rect></g>`;
		})
		.join('');

	return `
		<svg class="trend-chart" viewBox="0 0 ${width} ${height}" role="img" aria-label="Trend chart">
			${bars}
		</svg>
	`;
}

function formatGrowth(value) {
	const sign = value > 0 ? '+' : '';

	return `${sign}${Number(value).toFixed(2)}%`;
}

function renderProducts() {
	const panel = document.querySelector('#products-panel');
	if (!panel) {
		return;
	}

	if (state.loading) {
		panel.innerHTML = `
			<h2>Products</h2>
			<p class="muted">Loading products...</p>
		`;
		return;
	}

	const cards = state.products
		.map((product) => {
			const price = Number(product.price || 0).toFixed(2);
			const addButton = state.token
				? `<button data-action="add-to-cart" data-product-id="${escapeHtml(String(product.id))}" type="button">Add To Cart</button>`
				: '<p class="muted">Login to add to cart.</p>';
			return `
				<div class="product-card">
					<p class="name">${escapeHtml(product.name)}</p>
					<p class="muted">Slug: ${escapeHtml(product.slug)}</p>
					<p class="muted">Status: ${escapeHtml(product.status || 'active')}</p>
					<p class="meta">$${price} | Stock: ${escapeHtml(String(product.stock ?? 0))}</p>
					<div class="row product-actions">${addButton}</div>
					<div class="row product-actions">
						<button data-action="show-product-details" data-product-id="${escapeHtml(String(product.id))}" type="button" class="secondary">Details</button>
					</div>
				</div>
			`;
		})
		.join('');

	const details = state.selectedProduct
		? `
			<div class="details-card">
				<div class="row between">
					<h2>Product Details</h2>
					<button data-action="hide-product-details" type="button" class="secondary">Close</button>
				</div>
				<p><strong>Name:</strong> ${escapeHtml(state.selectedProduct.name)}</p>
				<p><strong>Slug:</strong> ${escapeHtml(state.selectedProduct.slug)}</p>
				<p><strong>Status:</strong> ${escapeHtml(state.selectedProduct.status || 'active')}</p>
				<p><strong>Description:</strong> ${escapeHtml(state.selectedProduct.description || 'No description')}</p>
			</div>
		`
		: '';

	const productPager = renderPager(
		'products',
		state.productsMeta.currentPage,
		state.productsMeta.lastPage,
		state.productsMeta.total,
	);

	panel.innerHTML = `
		<div class="row between">
			<h2>Products</h2>
			<button data-action="load-products" type="button" class="secondary">Refresh</button>
		</div>
		<form data-form="product-filters" class="filter-grid">
			<input name="search" placeholder="Search by name/description" value="${escapeHtml(state.productFilters.search)}">
			<select name="status">
				<option value="" ${state.productFilters.status === '' ? 'selected' : ''}>All statuses</option>
				<option value="active" ${state.productFilters.status === 'active' ? 'selected' : ''}>active</option>
				<option value="inactive" ${state.productFilters.status === 'inactive' ? 'selected' : ''}>inactive</option>
				<option value="out_of_stock" ${state.productFilters.status === 'out_of_stock' ? 'selected' : ''}>out_of_stock</option>
			</select>
			<select name="sort_by">
				<option value="created_at" ${state.productFilters.sortBy === 'created_at' ? 'selected' : ''}>Sort: created_at</option>
				<option value="name" ${state.productFilters.sortBy === 'name' ? 'selected' : ''}>Sort: name</option>
				<option value="price" ${state.productFilters.sortBy === 'price' ? 'selected' : ''}>Sort: price</option>
			</select>
			<select name="sort_dir">
				<option value="desc" ${state.productFilters.sortDir === 'desc' ? 'selected' : ''}>Dir: desc</option>
				<option value="asc" ${state.productFilters.sortDir === 'asc' ? 'selected' : ''}>Dir: asc</option>
			</select>
			<button type="submit">Apply</button>
			<button type="button" class="secondary" data-action="clear-product-filters">Clear</button>
		</form>
		${cards || '<p class="muted">No products found for this tenant.</p>'}
		${productPager}
		${details}
	`;
}

function renderOrders() {
	const panel = document.querySelector('#orders-panel');
	if (!panel) {
		return;
	}

	if (!state.user || !state.token) {
		panel.innerHTML = `
			<h2>Orders</h2>
			<p class="muted">Login to view your order history.</p>
		`;
		return;
	}

	if (state.ordersLoading) {
		panel.innerHTML = `
			<h2>Orders</h2>
			<p class="muted">Loading orders...</p>
		`;
		return;
	}

	const cards = state.orders
		.map((order) => {
			const total = Number(order.total || 0).toFixed(2);
			const controls = state.user.role === 'admin'
				? `
					<div class="order-controls">
						<select id="order-status-${order.id}">
							<option value="pending" ${order.status === 'pending' ? 'selected' : ''}>pending</option>
							<option value="processing" ${order.status === 'processing' ? 'selected' : ''}>processing</option>
							<option value="shipped" ${order.status === 'shipped' ? 'selected' : ''}>shipped</option>
							<option value="delivered" ${order.status === 'delivered' ? 'selected' : ''}>delivered</option>
							<option value="cancelled" ${order.status === 'cancelled' ? 'selected' : ''}>cancelled</option>
						</select>
						<select id="order-payment-status-${order.id}">
							<option value="pending" ${order.payment_status === 'pending' ? 'selected' : ''}>pending</option>
							<option value="paid" ${order.payment_status === 'paid' ? 'selected' : ''}>paid</option>
							<option value="failed" ${order.payment_status === 'failed' ? 'selected' : ''}>failed</option>
							<option value="refunded" ${order.payment_status === 'refunded' ? 'selected' : ''}>refunded</option>
						</select>
						<button data-action="update-order-status" data-order-id="${escapeHtml(String(order.id))}" type="button">Update</button>
					</div>
				`
				: '';
			return `
				<div class="order-card">
					<p class="name">${escapeHtml(order.order_number)}</p>
					<p class="muted">Status: ${escapeHtml(order.status)} | Payment: ${escapeHtml(order.payment_status)}</p>
					<p class="meta">$${total}</p>
					${controls}
				</div>
			`;
		})
		.join('');

	const orderPager = renderPager(
		'orders',
		state.ordersMeta.currentPage,
		state.ordersMeta.lastPage,
		state.ordersMeta.total,
	);

	const orderFilters = `
		<form data-form="order-filters" class="order-filter-grid">
			<select name="status">
				<option value="" ${state.orderFilters.status === '' ? 'selected' : ''}>All statuses</option>
				<option value="pending" ${state.orderFilters.status === 'pending' ? 'selected' : ''}>pending</option>
				<option value="processing" ${state.orderFilters.status === 'processing' ? 'selected' : ''}>processing</option>
				<option value="shipped" ${state.orderFilters.status === 'shipped' ? 'selected' : ''}>shipped</option>
				<option value="delivered" ${state.orderFilters.status === 'delivered' ? 'selected' : ''}>delivered</option>
				<option value="cancelled" ${state.orderFilters.status === 'cancelled' ? 'selected' : ''}>cancelled</option>
			</select>
			<select name="payment_status">
				<option value="" ${state.orderFilters.paymentStatus === '' ? 'selected' : ''}>All payments</option>
				<option value="pending" ${state.orderFilters.paymentStatus === 'pending' ? 'selected' : ''}>pending</option>
				<option value="paid" ${state.orderFilters.paymentStatus === 'paid' ? 'selected' : ''}>paid</option>
				<option value="failed" ${state.orderFilters.paymentStatus === 'failed' ? 'selected' : ''}>failed</option>
				<option value="refunded" ${state.orderFilters.paymentStatus === 'refunded' ? 'selected' : ''}>refunded</option>
			</select>
			<input type="date" name="from_date" value="${escapeHtml(state.orderFilters.fromDate)}">
			<input type="date" name="to_date" value="${escapeHtml(state.orderFilters.toDate)}">
			<select name="sort_by">
				<option value="created_at" ${state.orderFilters.sortBy === 'created_at' ? 'selected' : ''}>Sort: created_at</option>
				<option value="total" ${state.orderFilters.sortBy === 'total' ? 'selected' : ''}>Sort: total</option>
				<option value="order_number" ${state.orderFilters.sortBy === 'order_number' ? 'selected' : ''}>Sort: order_number</option>
			</select>
			<select name="sort_dir">
				<option value="desc" ${state.orderFilters.sortDir === 'desc' ? 'selected' : ''}>Dir: desc</option>
				<option value="asc" ${state.orderFilters.sortDir === 'asc' ? 'selected' : ''}>Dir: asc</option>
			</select>
			<button type="submit">Apply</button>
			<button type="button" class="secondary" data-action="clear-order-filters">Clear</button>
		</form>
	`;

	panel.innerHTML = `
		<div class="row between">
			<h2>Orders</h2>
			<div class="row">
				<button data-action="export-orders-csv" type="button" class="secondary">Export CSV</button>
				<button data-action="load-orders" type="button" class="secondary">Refresh</button>
			</div>
		</div>
		${orderFilters}
		${cards || '<p class="muted">No orders yet.</p>'}
		${orderPager}
	`;
}

function renderPager(prefix, currentPage, lastPage, totalItems) {
	const prevDisabled = currentPage <= 1 ? 'disabled' : '';
	const nextDisabled = currentPage >= lastPage ? 'disabled' : '';

	return `
		<div class="pager">
			<button type="button" data-action="${prefix}-prev-page" class="secondary" ${prevDisabled}>Prev</button>
			<p class="muted">Page ${currentPage} / ${lastPage} (${totalItems} total)</p>
			<button type="button" data-action="${prefix}-next-page" class="secondary" ${nextDisabled}>Next</button>
		</div>
	`;
}

function renderCart() {
	const panel = document.querySelector('#cart-panel');
	if (!panel) {
		return;
	}

	if (!state.user || !state.token) {
		panel.innerHTML = `
			<h2>Cart</h2>
			<p class="muted">Login to access cart and checkout.</p>
		`;
		return;
	}

	if (state.cartLoading) {
		panel.innerHTML = `
			<h2>Cart</h2>
			<p class="muted">Loading cart...</p>
		`;
		return;
	}

	const items = state.cart?.items || [];
	const total = Number(state.cart?.total || 0).toFixed(2);
	const itemCards = items
		.map((item) => {
			const name = item.product?.name || `Product #${item.product_id}`;
			const price = Number(item.price || 0).toFixed(2);
			return `
				<div class="cart-item">
					<div>
						<p class="name">${escapeHtml(name)}</p>
						<p class="muted">$${price} x ${escapeHtml(String(item.quantity))}</p>
					</div>
					<div class="row">
						<button data-action="dec-item" data-item-id="${escapeHtml(String(item.id))}" data-quantity="${escapeHtml(String(item.quantity))}" type="button">-</button>
						<button data-action="inc-item" data-item-id="${escapeHtml(String(item.id))}" data-quantity="${escapeHtml(String(item.quantity))}" type="button">+</button>
						<button data-action="remove-item" data-item-id="${escapeHtml(String(item.id))}" type="button" class="secondary">Remove</button>
					</div>
				</div>
			`;
		})
		.join('');

	panel.innerHTML = `
		<div class="row between">
			<h2>Cart</h2>
			<button data-action="load-cart" type="button" class="secondary">Refresh</button>
		</div>
		${itemCards || '<p class="muted">Cart is empty.</p>'}
		<p class="cart-total">Total: $${total}</p>

		<form data-form="checkout" class="stack checkout-form">
			<h2>Checkout</h2>
			<label>Country</label>
			<input name="country" value="${escapeHtml(state.shipping.country)}" required>
			<label>City</label>
			<input name="city" value="${escapeHtml(state.shipping.city)}" required>
			<label>Street</label>
			<input name="street" value="${escapeHtml(state.shipping.street)}" required>
			<button type="submit">Place Order</button>
		</form>
	`;
}

function renderAdmin() {
	const panel = document.querySelector('#admin-panel');
	if (!panel) {
		return;
	}

	if (!state.user || !state.token) {
		panel.innerHTML = `
			<h2>Admin Panel</h2>
			<p class="muted">Login as admin to create categories and products.</p>
		`;
		return;
	}

	if (state.user.role !== 'admin') {
		panel.innerHTML = `
			<h2>Admin Panel</h2>
			<p class="muted">Current role is ${escapeHtml(state.user.role)}. Admin permissions are required.</p>
		`;
		return;
	}

	const categoryOptions = state.categories
		.map((category) => `<option value="${escapeHtml(String(category.id))}">${escapeHtml(category.name)}</option>`)
		.join('');

	const categoryCards = state.categories
		.map((category) => `
			<div class="category-card">
				<p class="name">${escapeHtml(category.name)}</p>
				<p class="muted">Slug: ${escapeHtml(category.slug)}</p>
			</div>
		`)
		.join('');

	const categoryPager = renderPager(
		'categories',
		state.categoriesMeta.currentPage,
		state.categoriesMeta.lastPage,
		state.categoriesMeta.total,
	);

	panel.innerHTML = `
		<div class="row between">
			<h2>Admin Panel</h2>
			<button data-action="load-categories" type="button" class="secondary">Refresh Categories</button>
		</div>

		<p class="muted">${state.categoriesLoading ? 'Loading categories...' : `Loaded ${state.categories.length} categories on this page (${state.categoriesMeta.total} total).`}</p>

		<form data-form="category-filters" class="category-filter-grid">
			<input name="search" placeholder="Search categories by name" value="${escapeHtml(state.categoryFilters.search)}">
			<button type="submit">Apply</button>
			<button type="button" class="secondary" data-action="clear-category-filters">Clear</button>
		</form>

		<div class="category-list">
			${categoryCards || '<p class="muted">No categories found.</p>'}
		</div>
		${categoryPager}

		<div class="admin-grid">
			<form data-form="create-category" class="stack admin-form">
				<h2>Create Category</h2>
				<label>Name</label>
				<input name="name" placeholder="Sneakers" required>
				<button type="submit">Create Category</button>
			</form>

			<form data-form="create-product" class="stack admin-form">
				<h2>Create Product</h2>
				<label>Name</label>
				<input name="name" placeholder="Air Runner" required>
				<label>Price</label>
				<input name="price" type="number" min="0" step="0.01" placeholder="199.99" required>
				<label>Stock</label>
				<input name="stock" type="number" min="0" step="1" placeholder="10" value="0">
				<label>Category (optional)</label>
				<select name="category_id">
					<option value="">No category</option>
					${categoryOptions}
				</select>
				<button type="submit" class="secondary">Create Product</button>
			</form>
		</div>
	`;
}

function renderStatus() {
	const panel = document.querySelector('#status-panel');
	if (!panel) {
		return;
	}

	const message = state.error
		? `<p class="error">${escapeHtml(state.error)}</p>`
		: `<p class="ok">${escapeHtml(state.message || 'Ready.')}</p>`;

	panel.innerHTML = `
		<h2>API Status</h2>
		${message}
	`;
}

function escapeHtml(value) {
	return String(value)
		.replaceAll('&', '&amp;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;')
		.replaceAll('"', '&quot;')
		.replaceAll("'", '&#039;');
}
