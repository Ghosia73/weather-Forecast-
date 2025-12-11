// app.js

const elements = {
    searchInput: document.getElementById('city-search'),
    searchBtn: document.getElementById('search-btn'),
    locationBtn: document.getElementById('location-btn'),
    unitToggle: document.getElementById('unit-toggle'),
    favToggle: document.getElementById('fav-toggle'),
    favPanel: document.getElementById('favorites-panel'),
    favList: document.getElementById('favorites-list'),
    addFavBtn: document.getElementById('add-fav-btn'),

    // Current Weather
    cityName: document.getElementById('city-name'),
    currentDate: document.getElementById('current-date'),
    currentTemp: document.getElementById('current-temp'),
    currentDesc: document.getElementById('current-desc'),
    currentIcon: document.getElementById('current-icon'),
    humidity: document.getElementById('humidity'),
    windSpeed: document.getElementById('wind-speed'),

    // Forecast
    forecastGrid: document.getElementById('forecast-grid')
};

let state = {
    city: 'London', // Default
    units: 'metric', // 'metric' or 'imperial'
    favorites: []
};

// --- Initialization ---
document.addEventListener('DOMContentLoaded', () => {
    loadFavorites();
    fetchWeather(state.city);

    // Event Listeners
    elements.searchBtn.addEventListener('click', handleSearch);
    elements.searchInput.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') handleSearch();
    });

    elements.locationBtn.addEventListener('click', handleLocationSearch);

    elements.unitToggle.addEventListener('click', toggleUnits);
    elements.favToggle.addEventListener('click', () => {
        elements.favPanel.classList.toggle('hidden');
    });

    elements.addFavBtn.addEventListener('click', addToFavorites);
});

// --- Core Functions ---

async function fetchWeather(query, isCoords = false) {
    showLoading();
    try {
        let url = `api/forecast.php?units=${state.units}`;
        if (isCoords) {
            url += `&lat=${query.lat}&lon=${query.lon}`;
        } else {
            url += `&city=${encodeURIComponent(query)}`;
        }

        const response = await fetch(url);
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || 'Failed to fetch weather');
        }

        renderCurrentWeather(data);
        renderForecast(data.daily);
        updateBackground(data.current.weather[0].main);

        state.city = data.city.split(',')[0]; // Update state with returned city name

    } catch (error) {
        console.error(error);
        alert(error.message);
        elements.forecastGrid.innerHTML = `<div class="loading-msg">Error: ${error.message}</div>`;
    }
}

function updateBackground(weatherMain) {
    const body = document.body;
    body.className = ''; // Reset

    const condition = weatherMain.toLowerCase();
    if (condition.includes('clear')) {
        body.classList.add('bg-sunny');
    } else if (condition.includes('cloud')) {
        body.classList.add('bg-cloudy');
    } else if (condition.includes('rain') || condition.includes('drizzle')) {
        body.classList.add('bg-rainy');
    } else if (condition.includes('snow')) {
        body.classList.add('bg-snowy');
    } else if (condition.includes('thunder')) {
        body.classList.add('bg-stormy');
    } else {
        body.classList.add('bg-default');
    }
}

function renderCurrentWeather(data) {
    const current = data.current;
    const weather = current.weather[0];

    elements.cityName.textContent = data.city;
    elements.currentDate.textContent = new Date().toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' });
    elements.currentTemp.textContent = `${Math.round(current.temp)}°`;
    elements.currentDesc.textContent = weather.description;
    // Use local assets or reliable CDN. OpenWeatherMap icons are fine.
    elements.currentIcon.src = `http://openweathermap.org/img/wn/${weather.icon}@4x.png`;
    elements.humidity.textContent = `${current.humidity}%`;

    const speedUnit = state.units === 'metric' ? 'km/h' : 'mph'; // Open-Meteo uses km/h by default for metric
    elements.windSpeed.textContent = `${current.wind_speed} ${speedUnit}`;
}

function renderForecast(dailyData) {
    elements.forecastGrid.innerHTML = '';

    dailyData.forEach((day, index) => {
        const date = new Date(day.dt * 1000);
        const dayName = date.toLocaleDateString('en-US', { weekday: 'short' });
        const weather = day.weather[0];
        const min = Math.round(day.temp.min);
        const max = Math.round(day.temp.max);
        const pop = Math.round(day.pop * 100);

        const card = document.createElement('div');
        card.className = 'forecast-card';
        card.style.animationDelay = `${index * 0.1}s`; // Staggered animation
        card.innerHTML = `
            <div class="day-name">${dayName}</div>
            <img class="forecast-icon" src="http://openweathermap.org/img/wn/${weather.icon}@2x.png" alt="${weather.main}">
            <div class="forecast-temps">
                <span class="high-temp">${max}°</span>
                <span class="low-temp">${min}°</span>
            </div>
            ${pop > 0 ? `<div class="precip"><i class="fas fa-umbrella"></i> ${pop}%</div>` : ''}
        `;

        elements.forecastGrid.appendChild(card);
    });
}

function handleSearch() {
    const city = elements.searchInput.value.trim();
    if (city) {
        fetchWeather(city);
        elements.searchInput.value = '';
    }
}

function handleLocationSearch() {
    if (navigator.geolocation) {
        showLoading();
        navigator.geolocation.getCurrentPosition(
            (position) => {
                fetchWeather({
                    lat: position.coords.latitude,
                    lon: position.coords.longitude
                }, true);
            },
            (error) => {
                alert("Unable to retrieve your location. Please search manually.");
                console.error(error);
            }
        );
    } else {
        alert("Geolocation is not supported by your browser.");
    }
}

function toggleUnits() {
    state.units = state.units === 'metric' ? 'imperial' : 'metric';
    elements.unitToggle.textContent = state.units === 'metric' ? '°C' : '°F';
    fetchWeather(state.city); // Note: If using coords, this re-fetches by city name which is fine as state.city is updated
}

function showLoading() {
    elements.forecastGrid.innerHTML = '<div class="loading-msg">Loading...</div>';
}

// --- Favorites ---

async function loadFavorites() {
    try {
        const response = await fetch('api/favorites.php');
        const favs = await response.json();
        state.favorites = favs;
        renderFavorites();
    } catch (e) {
        console.error("Failed to load favorites", e);
    }
}

function renderFavorites() {
    elements.favList.innerHTML = '';
    if (state.favorites.length === 0) {
        elements.favList.innerHTML = '<li>No favorites yet</li>';
        return;
    }

    state.favorites.forEach(fav => {
        const li = document.createElement('li');
        li.innerHTML = `
            <span onclick="fetchWeather('${fav.city}')">${fav.city}</span>
            <i class="fas fa-times remove-fav" onclick="removeFavorite('${fav.city}')"></i>
        `;
        elements.favList.appendChild(li);
    });
}

async function addToFavorites() {
    if (!state.city) return;

    try {
        const response = await fetch('api/favorites.php', {
            method: 'POST',
            body: JSON.stringify({ city: state.city })
        });
        const result = await response.json();
        if (result.favorites) {
            state.favorites = result.favorites;
            renderFavorites();
            alert(`Added ${state.city} to favorites!`);
        } else if (result.message) {
            alert(result.message);
        }
    } catch (e) {
        console.error(e);
    }
}

// Expose to window for onclick handlers in HTML string
window.removeFavorite = async (city) => {
    try {
        const response = await fetch('api/favorites.php', {
            method: 'DELETE',
            body: JSON.stringify({ city })
        });
        const result = await response.json();
        if (result.favorites) {
            state.favorites = result.favorites;
            renderFavorites();
        }
    } catch (e) {
        console.error(e);
    }
};

window.fetchWeather = fetchWeather;
