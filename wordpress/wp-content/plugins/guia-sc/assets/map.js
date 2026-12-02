(() => {
    const element = document.getElementById('gsc-map');
    if (!element || !window.L) return;
    const points = JSON.parse(element.dataset.points);
    const map = L.map(element, { scrollWheelZoom: false }).setView([-22.018, -47.891], 13);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19
    }).addTo(map);
    const bounds = [];
    for (const entry of points) {
        const point = [entry.point.lat, entry.point.lng];
        const link = document.createElement('a');
        link.href = entry.url;
        link.textContent = entry.name;
        L.marker(point, { title: entry.name, alt: entry.name }).addTo(map).bindPopup(link);
        bounds.push(point);
    }
    if (bounds.length > 0) map.fitBounds(bounds, { maxZoom: 15, padding: [24, 24] });
})();
