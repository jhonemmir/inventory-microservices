let productId = 1;
let chart;
let chartData = [];
let lastHealth = null;
let catalog = [];

const apiKey = document.querySelector('meta[name="api-key"]')?.content || '';

function apiHeaders() {
    return {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-API-Key': apiKey
    };
}

// --- CONFIGURACIÓN SWEETALERT (MODO OSCURO) ---
const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3000,
    timerProgressBar: true,
    background: '#1f2937',
    color: '#fff',
    didOpen: (toast) => {
        toast.addEventListener('mouseenter', Swal.stopTimer);
        toast.addEventListener('mouseleave', Swal.resumeTimer);
    }
});

const serviceLabels = {
    mysql: 'Connected',
    redis: 'Hit',
    rabbitmq: 'Connected'
};

function initChart() {
    const options = {
        chart: {
            type: 'area',
            height: 250,
            animations: { enabled: true, easing: 'linear', dynamicAnimation: { speed: 1000 } },
            toolbar: { show: false },
            background: 'transparent'
        },
        series: [{ name: 'Stock', data: [] }],
        stroke: { curve: 'smooth', width: 2 },
        colors: ['#6366f1'],
        fill: {
            type: 'gradient',
            gradient: { shadeIntensity: 1, opacityFrom: 0.7, opacityTo: 0.1, stops: [0, 90, 100] }
        },
        theme: { mode: 'dark' },
        xaxis: { categories: [], labels: { show: false }, tooltip: { enabled: false } },
        yaxis: { min: 0, max: 80 },
        grid: { borderColor: '#374151' }
    };

    chart = new ApexCharts(document.querySelector("#stockChart"), options);
    chart.render();
}

function addLog(message, type = 'info') {
    const terminal = document.getElementById('terminal-log');
    const time = new Date().toLocaleTimeString('es-ES', { hour12: false });
    let color = 'text-gray-400';

    if (type === 'success') color = 'text-green-400';
    if (type === 'warning') color = 'text-yellow-400';
    if (type === 'error') color = 'text-red-400';

    const div = document.createElement('div');
    div.className = `${color} mt-1`;
    div.innerText = `[${time}] ${message}`;

    terminal.appendChild(div);
    terminal.scrollTop = terminal.scrollHeight;
}

function setServiceStatus(name, healthy) {
    const status = document.getElementById(`${name}-status`);
    const dot = document.getElementById(`${name}-dot`);

    if (!status || !dot) return;

    status.innerText = healthy ? serviceLabels[name] : 'Down';
    status.className = `text-xs ${healthy ? 'text-gray-500' : 'text-red-400'}`;
    dot.className = `w-3 h-3 rounded-full ${
        healthy
            ? 'bg-green-500 shadow-[0_0_10px_rgba(34,197,94,0.5)]'
            : 'bg-red-500 shadow-[0_0_10px_rgba(239,68,68,0.5)]'
    }`;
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
        const prediction = data.prediction_text || data.ai_prediction || 'Calculando...';

        document.getElementById('product-title').innerText = data.product;
        document.getElementById('stock-count').innerText = data.stock;
        document.getElementById('prediction-text').innerText = prediction;

        const meta = document.getElementById('prediction-meta');
        if (data.prediction) {
            const method = data.prediction.method === 'moving_average_14d'
                ? 'Media móvil 14d'
                : data.prediction.method;
            const confidence = data.prediction.confidence || 'n/a';
            const sampleDays = data.prediction.sample_days || 0;
            meta.innerText = `${method} · Confianza ${confidence} · ${sampleDays} día(s) de muestra`;
        } else {
            meta.innerText = '';
        }

        const badge = document.getElementById('data-source');
        if (data.source.includes('Redis')) {
            badge.className = "text-xs px-2 py-1 rounded border bg-green-900 text-green-300 border-green-600";
            badge.innerText = "⚡ " + data.source;
        } else {
            badge.className = "text-xs px-2 py-1 rounded border bg-gray-700 text-gray-300 border-gray-500";
            badge.innerText = "💾 " + data.source;
        }

        const aiBox = document.getElementById('ai-box');
        if (prediction.includes('CRÍTICO') || prediction.toLowerCase().includes('agot')) {
            aiBox.className = "bg-red-900/30 border border-red-500/50 rounded-lg p-3 mt-4 animate-pulse";
        } else {
            aiBox.className = "bg-indigo-900/30 border border-indigo-500/50 rounded-lg p-3 mt-4 transition-all duration-300";
        }

        if (chartData.length > 15) chartData.shift();
        chartData.push(data.stock);
        chart.updateSeries([{ data: chartData }]);

    } catch (error) {
        console.error('Error fetching product:', error);
    }
}

async function simulateSale() {
    const btn = document.getElementById('btn-sell');
    btn.disabled = true;
    btn.innerHTML = '🔄 Enviando...';

    addLog('🚀 Iniciando transacción de venta...', 'warning');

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
                ? '📤 Evento publicado en inventory_events'
                : '⏳ Venta guardada en outbox; reintentando envío',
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
            btn.disabled = false;
            btn.innerHTML = '💸 Vender (5)';
        }, 1000);

        setTimeout(fetchProduct, 6000);

    } catch (error) {
        addLog(`❌ ${error.message}`, 'error');

        Swal.fire({
            icon: 'error',
            title: 'No se pudo vender',
            text: error.message,
            background: '#1f2937',
            color: '#fff'
        });

        btn.disabled = false;
        btn.innerHTML = '💸 Vender (5)';
    }
}

async function restockProduct() {
    const btn = document.getElementById('btn-restock');
    const originalText = btn.innerHTML;

    btn.disabled = true;
    btn.innerHTML = '🚛 Cargando...';
    addLog('📦 Iniciando orden de compra con proveedores...', 'info');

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
                ? '📥 Stock recibido y evento publicado en inventory_events'
                : '📥 Stock recibido; evento guardado en outbox',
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
            btn.disabled = false;
            btn.innerHTML = originalText;
        }, 1000);

        setTimeout(fetchProduct, 6000);

    } catch (error) {
        addLog(`❌ ${error.message}`, 'error');
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

async function resetSimulation() {
    const result = await Swal.fire({
        title: '¿Reiniciar simulación?',
        text: "Esto borrará las ventas del producto seleccionado y reiniciará su stock a 50.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, borrar todo',
        cancelButtonText: 'Cancelar',
        background: '#1f2937',
        color: '#fff'
    });

    if (!result.isConfirmed) return;

    addLog('🔄 Iniciando reseteo del sistema...', 'warning');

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

        addLog('✨ Sistema formateado. Listo para nueva demo.', 'success');

        Swal.fire({
            title: '¡Reiniciado!',
            text: 'El sistema está limpio y listo.',
            icon: 'success',
            background: '#1f2937',
            color: '#fff',
            timer: 2000,
            showConfirmButton: false
        });

        fetchProduct();
        fetchProducts();
        fetchHealth();

    } catch (error) {
        addLog(`❌ ${error.message}`, 'error');

        Swal.fire({
            icon: 'error',
            title: 'Reset no disponible',
            text: error.message,
            background: '#1f2937',
            color: '#fff'
        });
    }
}

async function openProductForm(product = null) {
    const isEdit = Boolean(product);

    const result = await Swal.fire({
        title: isEdit ? 'Editar producto' : 'Nuevo producto',
        html: `
            <input id="swal-name" class="swal2-input" placeholder="Nombre">
            <input id="swal-price" class="swal2-input" placeholder="Precio" type="number" min="0" step="0.01">
            <input id="swal-stock" class="swal2-input" placeholder="Stock" type="number" min="0" step="1">
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonText: isEdit ? 'Guardar' : 'Crear',
        cancelButtonText: 'Cancelar',
        background: '#1f2937',
        color: '#fff',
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
            icon: 'error',
            title: 'No se pudo guardar',
            text: error.message,
            background: '#1f2937',
            color: '#fff'
        });
    }
}

async function deleteSelectedProduct() {
    const product = catalog.find((item) => item.id === productId);

    if (!product) {
        Swal.fire({
            icon: 'warning',
            title: 'Producto no disponible',
            text: 'Selecciona un producto de la lista.',
            background: '#1f2937',
            color: '#fff'
        });
        return;
    }

    const result = await Swal.fire({
        title: `¿Eliminar ${product.name}?`,
        text: 'También se eliminarán sus ventas asociadas.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        background: '#1f2937',
        color: '#fff'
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

        addLog(`🗑️ Producto eliminado: ${product.name}`, 'warning');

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
            icon: 'error',
            title: 'No se pudo eliminar',
            text: error.message,
            background: '#1f2937',
            color: '#fff'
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
