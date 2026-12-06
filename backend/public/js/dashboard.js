let productId = 1;
let chart;
let chartData = [];
let lastHealth = null;
let catalog = [];

const apiKey = document.querySelector('meta[name="api-key"]')?.content || '';
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const SWAL_THEME = {
    background: '#fffcf5',
    color: '#171717',
    cancelButtonColor: '#57534e'
};

function apiHeaders() {
    return {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-API-Key': apiKey
    };
}

function setButtonLoading(button, text) {
    const label = button.querySelector('.btn-label');
    if (label) label.textContent = text;
    button.disabled = true;
    button.classList.add('is-loading');
}

function clearButtonLoading(button, text) {
    const label = button.querySelector('.btn-label');
    if (label) label.textContent = text;
    button.disabled = false;
    button.classList.remove('is-loading');
}

function formatPrice(value) {
    const amount = Number(value);
    return Number.isFinite(amount) ? `$ ${amount.toFixed(2)}` : '$ —';
}

// --- CONFIGURACIÓN SWEETALERT ---
const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3000,
    timerProgressBar: true,
    background: '#fffcf5',
    color: '#171717',
    didOpen: (toast) => {
        toast.addEventListener('mouseenter', Swal.stopTimer);
        toast.addEventListener('mouseleave', Swal.resumeTimer);
    }
});

const serviceLabels = {
    mysql: 'Conectado',
    redis: 'Cache hit',
    rabbitmq: 'Conectado'
};

function initChart() {
    const options = {
        chart: {
            type: 'area',
            height: 290,
            fontFamily: 'JetBrains Mono, monospace',
            foreColor: '#6b6459',
            animations: {
                enabled: !reducedMotion,
                easing: 'linear',
                dynamicAnimation: { speed: 700 }
            },
            toolbar: { show: false },
            background: 'transparent'
        },
        series: [{ name: 'Stock', data: [] }],
        stroke: { curve: 'smooth', width: 2.5 },
        colors: ['#ea580c'],
        markers: {
            size: 4,
            colors: ['#ea580c'],
            strokeColors: '#fffcf5',
            strokeWidth: 2,
            hover: { size: 6 }
        },
        fill: {
            type: 'gradient',
            gradient: { shadeIntensity: 0, opacityFrom: 0.26, opacityTo: 0.02, stops: [0, 90, 100] }
        },
        dataLabels: { enabled: false },
        theme: { mode: 'light' },
        xaxis: {
            categories: [],
            labels: { show: false },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false }
        },
        yaxis: {
            min: 0,
            labels: {
                style: {
                    colors: '#6b6459',
                    fontFamily: 'JetBrains Mono, monospace',
                    fontSize: '10px'
                }
            }
        },
        grid: { borderColor: '#e4dccf', strokeDashArray: 4 },
        tooltip: {
            theme: 'light',
            style: { fontFamily: 'JetBrains Mono, monospace' }
        },
        noData: {
            text: 'Esperando eventos…',
            style: {
                color: '#6b6459',
                fontFamily: 'JetBrains Mono, monospace'
            }
        }
    };

    chart = new ApexCharts(document.querySelector('#stockChart'), options);
    chart.render();
}

function addLog(message, type = 'info') {
    const terminal = document.getElementById('terminal-log');
    const time = new Date().toLocaleTimeString('es-CO', { hour12: false });
    const logTypes = {
        info: 'log-info',
        success: 'log-success',
        warning: 'log-warning',
        error: 'log-error'
    };

    const div = document.createElement('div');
    div.className = `log-line ${logTypes[type] || 'log-info'}`;
    div.textContent = `[${time}] ${message}`;

    terminal.appendChild(div);
    terminal.scrollTop = terminal.scrollHeight;
}

function setServiceStatus(name, healthy) {
    const status = document.getElementById(`${name}-status`);
    const dot = document.getElementById(`${name}-dot`);

    if (!status || !dot) return;

    status.textContent = healthy ? serviceLabels[name] : 'Down';
    status.className = `service-state ${healthy ? 'is-ok' : 'is-down'}`;
    dot.className = `status-dot ${healthy ? 'is-ok' : 'is-down'}`;
}

async function fetchHealth() {
    try {
        const response = await fetch('/api/health', {
            headers: { 'Accept': 'application/json' }
        });
        const data = await response.json();
        const checks = data.checks || {};

        setServiceStatus('mysql', checks.database === true);
        setServiceStatus('redis', checks.redis === true);
        setServiceStatus('rabbitmq', checks.rabbitmq === true);

        const serialized = JSON.stringify(checks);
        if (serialized !== lastHealth) {
            const healthy = data.status === 'ok';
            addLog(
                `Health: MySQL ${checks.database ? 'OK' : 'DOWN'}, Redis ${checks.redis ? 'OK' : 'DOWN'}, RabbitMQ ${checks.rabbitmq ? 'OK' : 'DOWN'}`,
                healthy ? 'success' : 'warning'
            );
            lastHealth = serialized;
        }
    } catch (error) {
        console.error('Error fetching health:', error);
        setServiceStatus('mysql', false);
        setServiceStatus('redis', false);
        setServiceStatus('rabbitmq', false);
    }
}

async function fetchProducts() {
    try {
        const response = await fetch('/api/products', {
            headers: { 'Accept': 'application/json' }
        });

        if (!response.ok) {
            throw new Error(`No se pudo cargar la lista de productos (${response.status})`);
        }

        const products = await response.json();
        catalog = products;
        const select = document.getElementById('product-select');
        select.innerHTML = '';

        products.forEach((product) => {
            const option = document.createElement('option');
            option.value = String(product.id);
            option.textContent = `${product.name} (#${product.id})`;
            select.appendChild(option);
        });

        if (products.length === 0) {
            const option = document.createElement('option');
            option.value = '1';
            option.textContent = 'Sin productos';
            select.appendChild(option);
            return;
        }

        if (!products.some((product) => product.id === productId)) {
            productId = products[0].id;
        }

        select.value = String(productId);
    } catch (error) {
        console.error('Error fetching products:', error);
    }
}

async function fetchProduct() {
    try {
        const response = await fetch(`/api/products/${productId}`, {
            headers: { 'Accept': 'application/json' }
        });

        if (!response.ok) {
            throw new Error(`No se pudo consultar el producto (${response.status})`);
        }

        const data = await response.json();
        const prediction = String(
            data.prediction_text || data.ai_prediction || 'Calculando...'
        ).replace(/^⚠️\s*/, '');
        const stock = Number(data.stock) || 0;

        document.getElementById('product-title').textContent = data.product;
        document.getElementById('stock-count').textContent = stock;
        document.getElementById('prediction-text').textContent = prediction;
        document.getElementById('product-id').textContent = `SKU #${productId}`;
        document.getElementById('product-price').textContent = formatPrice(data.price);
        document.getElementById('last-sync').textContent =
            `Actualizado ${new Date().toLocaleTimeString('es-CO', { hour12: false })}`;

        const stockState = stock <= 0 || stock < 15 ? 'critical' : stock < 30 ? 'low' : 'ok';
        const stockStateEl = document.getElementById('stock-state');
        stockStateEl.textContent = stock <= 0
            ? 'Sin stock'
            : stock < 15
                ? 'Crítico'
                : stock < 30
                    ? 'Stock bajo'
                    : 'Saludable';
        stockStateEl.className = `stock-state is-${stockState}`;

        const gaugeFill = document.getElementById('stock-gauge-fill');
        gaugeFill.style.width = `${Math.max(0, Math.min(100, stock))}%`;
        gaugeFill.className = `stock-gauge-fill is-${stockState}`;

        const meta = document.getElementById('prediction-meta');
        if (data.prediction) {
            const method = data.prediction.method === 'moving_average_14d'
                ? 'Media móvil 14d'
                : data.prediction.method;
            const confidence = data.prediction.confidence || 'n/a';
            const sampleDays = data.prediction.sample_days || 0;
            const velocity = Number(data.prediction.daily_velocity || 0).toFixed(1);
            meta.textContent =
                `${method} · Confianza ${confidence} · ${sampleDays} día(s) · ${velocity} u/día`;
        } else {
            meta.textContent = 'Sin historial suficiente para calcular el forecast.';
        }

        const badge = document.getElementById('data-source');
        const isCache = String(data.source).includes('Redis');
        badge.className = `source-badge ${isCache ? 'is-cache' : 'is-db'}`;
        badge.textContent = data.source;

        const aiBox = document.getElementById('ai-box');
        const isCritical = /cr[ií]tico|sin stock|se agota hoy/i.test(prediction);
        const isPending = /calculando|sin historial|insuficientes/i.test(prediction);
        aiBox.className = `forecast-card ${isCritical ? 'is-critical' : isPending ? 'is-pending' : 'is-normal'}`;

        if (chartData.length > 15) chartData.shift();
        chartData.push(stock);
        chart.updateSeries([{ data: chartData }]);

    } catch (error) {
        console.error('Error fetching product:', error);
    }
}

async function simulateSale() {
    const btn = document.getElementById('btn-sell');
    setButtonLoading(btn, 'Enviando…');

    addLog('Iniciando transacción de venta...', 'warning');

    try {
        const response = await fetch('/api/sales', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ product_id: productId, quantity: 5 })
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(data.message || 'No se pudo registrar la venta.');
        }

        addLog(
            data.event_published
                ? 'Evento publicado en inventory_events'
                : 'Venta guardada en outbox; reintentando envío',
            data.event_published ? 'info' : 'warning'
        );

        Toast.fire({
            icon: data.event_published ? 'success' : 'info',
            title: 'Venta registrada',
            text: data.event_published
                ? 'Procesando en segundo plano...'
                : 'La predicción se actualizará cuando RabbitMQ esté disponible.'
        });

        setTimeout(() => {
            fetchProduct();
            fetchHealth();
            clearButtonLoading(btn, 'Vender 5');
        }, 1000);

        setTimeout(fetchProduct, 6000);

    } catch (error) {
        addLog(`Error: ${error.message}`, 'error');

        Swal.fire({
            ...SWAL_THEME,
            icon: 'error',
            title: 'No se pudo vender',
            text: error.message
        });

        clearButtonLoading(btn, 'Vender 5');
    }
}

async function restockProduct() {
    const btn = document.getElementById('btn-restock');
    setButtonLoading(btn, 'Cargando…');
    addLog('Iniciando orden de compra con proveedores...', 'info');

    try {
        const response = await fetch(`/api/products/${productId}/restock`, {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ quantity: 20 })
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(data.message || 'No se pudo reabastecer el stock.');
        }

        addLog(
            data.event_published
                ? 'Stock recibido y evento publicado en inventory_events'
                : 'Stock recibido; evento guardado en outbox',
            data.event_published ? 'success' : 'warning'
        );

        Toast.fire({
            icon: 'success',
            title: 'Surtido exitoso',
            text: `+20 unidades. Stock actual: ${data.new_stock}`
        });

        setTimeout(() => {
            fetchProduct();
            fetchHealth();
            clearButtonLoading(btn, 'Surtir 20');
        }, 1000);

        setTimeout(fetchProduct, 6000);

    } catch (error) {
        addLog(`Error: ${error.message}`, 'error');
        clearButtonLoading(btn, 'Surtir 20');
    }
}

async function resetSimulation() {
    const result = await Swal.fire({
        ...SWAL_THEME,
        title: '¿Reiniciar simulación?',
        text: 'Esto borrará las ventas del producto seleccionado y reiniciará su stock a 50.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#b91c1c',
        confirmButtonText: 'Sí, borrar todo',
        cancelButtonText: 'Cancelar'
    });

    if (!result.isConfirmed) return;

    addLog('Iniciando reseteo del sistema...', 'warning');

    try {
        const response = await fetch('/api/reset', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ product_id: productId })
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(data.message || 'El reset no está disponible.');
        }

        chartData = [];
        chart.updateSeries([{ data: [] }]);

        addLog('Sistema formateado. Listo para nueva demo.', 'success');

        Swal.fire({
            ...SWAL_THEME,
            title: '¡Reiniciado!',
            text: 'El sistema está limpio y listo.',
            icon: 'success',
            timer: 2000,
            showConfirmButton: false
        });

        fetchProduct();
        fetchProducts();
        fetchHealth();

    } catch (error) {
        addLog(`Error: ${error.message}`, 'error');

        Swal.fire({
            ...SWAL_THEME,
            icon: 'error',
            title: 'Reset no disponible',
            text: error.message
        });
    }
}

async function openProductForm(product = null) {
    const isEdit = Boolean(product);

    const result = await Swal.fire({
        ...SWAL_THEME,
        title: isEdit ? 'Editar producto' : 'Nuevo producto',
        html: `
            <input id="swal-name" class="swal2-input" placeholder="Nombre" aria-label="Nombre del producto">
            <input id="swal-price" class="swal2-input" placeholder="Precio" type="number" min="0" step="0.01" aria-label="Precio del producto">
            <input id="swal-stock" class="swal2-input" placeholder="Stock" type="number" min="0" step="1" aria-label="Stock del producto">
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonColor: '#ea580c',
        confirmButtonText: isEdit ? 'Guardar' : 'Crear',
        cancelButtonText: 'Cancelar',
        didOpen: () => {
            document.getElementById('swal-name').value = product ? product.name : '';
            document.getElementById('swal-price').value = product ? product.price : '';
            document.getElementById('swal-stock').value = product ? product.stock : '';
        },
        preConfirm: () => {
            const name = document.getElementById('swal-name').value.trim();
            const price = Number(document.getElementById('swal-price').value);
            const stock = Number(document.getElementById('swal-stock').value);

            if (!name) {
                Swal.showValidationMessage('El nombre es obligatorio.');
                return false;
            }

            if (!Number.isFinite(price) || price < 0) {
                Swal.showValidationMessage('El precio debe ser un número mayor o igual a 0.');
                return false;
            }

            if (!Number.isInteger(stock) || stock < 0) {
                Swal.showValidationMessage('El stock debe ser un entero mayor o igual a 0.');
                return false;
            }

            return { name, price, stock };
        }
    });

    if (!result.isConfirmed || !result.value) return;

    const values = result.value;

    try {
        const response = await fetch(
            isEdit ? `/api/products/${product.id}` : '/api/products',
            {
                method: isEdit ? 'PUT' : 'POST',
                headers: apiHeaders(),
                body: JSON.stringify(values)
            }
        );

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(data.message || 'No se pudo guardar el producto.');
        }

        await fetchProducts();

        if (!isEdit) {
            productId = data.data.id;
            document.getElementById('product-select').value = String(productId);
        }

        fetchProduct();

        Toast.fire({
            icon: 'success',
            title: isEdit ? 'Producto actualizado' : 'Producto creado',
            text: values.name
        });
    } catch (error) {
        Swal.fire({
            ...SWAL_THEME,
            icon: 'error',
            title: 'No se pudo guardar',
            text: error.message
        });
    }
}

async function deleteSelectedProduct() {
    const product = catalog.find((item) => item.id === productId);

    if (!product) {
        Swal.fire({
            ...SWAL_THEME,
            icon: 'warning',
            title: 'Producto no disponible',
            text: 'Selecciona un producto de la lista.'
        });
        return;
    }

    const result = await Swal.fire({
        ...SWAL_THEME,
        title: `¿Eliminar ${product.name}?`,
        text: 'También se eliminarán sus ventas asociadas.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#b91c1c',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    });

    if (!result.isConfirmed) return;

    try {
        const response = await fetch(`/api/products/${product.id}`, {
            method: 'DELETE',
            headers: apiHeaders()
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(data.message || 'No se pudo eliminar el producto.');
        }

        addLog(`Producto eliminado: ${product.name}`, 'warning');

        productId = 1;
        chartData = [];
        chart.updateSeries([{ data: [] }]);

        await fetchProducts();
        fetchProduct();

        Toast.fire({
            icon: 'success',
            title: 'Producto eliminado',
            text: product.name
        });
    } catch (error) {
        Swal.fire({
            ...SWAL_THEME,
            icon: 'error',
            title: 'No se pudo eliminar',
            text: error.message
        });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    initChart();
    fetchProducts();
    fetchProduct();
    fetchHealth();
    setInterval(fetchProduct, 5000);
    setInterval(fetchProducts, 30000);
    setInterval(fetchHealth, 10000);

    document.getElementById('product-select').addEventListener('change', (event) => {
        productId = parseInt(event.target.value, 10);
        chartData = [];
        chart.updateSeries([{ data: [] }]);
        fetchProduct();
    });

    document.getElementById('btn-new-product').addEventListener('click', () => openProductForm());
    document.getElementById('btn-edit-product').addEventListener('click', () => {
        const product = catalog.find((item) => item.id === productId);
        if (product) openProductForm(product);
    });
    document.getElementById('btn-delete-product').addEventListener('click', deleteSelectedProduct);

    addLog('Dashboard iniciado. Esperando eventos...', 'success');

    document.getElementById('btn-sell').addEventListener('click', simulateSale);
    document.getElementById('btn-restock').addEventListener('click', restockProduct);
});
