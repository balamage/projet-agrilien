const menuToggle = document.querySelector('.menu-toggle');
const mainNav = document.querySelector('.main-nav');

if (menuToggle && mainNav) {
  menuToggle.addEventListener('click', () => {
    const expanded = menuToggle.getAttribute('aria-expanded') === 'true';
    menuToggle.setAttribute('aria-expanded', String(!expanded));
    mainNav.classList.toggle('is-open', !expanded);
  });
}

const marketSearchForm = document.querySelector('[data-market-search]');
const marketResults = document.querySelector('[data-market-results]');
const marketSearchStatus = document.querySelector('[data-market-status]');

if (marketSearchForm && marketResults && marketSearchStatus) {
  let marketSearchTimer;
  let marketSearchController;

  const searchMarket = async () => {
    const parameters = new URLSearchParams();
    new FormData(marketSearchForm).forEach((value, name) => {
      if (typeof value === 'string' && value.trim() !== '') {
        parameters.append(name, value.trim());
      }
    });

    const url = new URL(marketSearchForm.action, window.location.href);
    url.search = parameters.toString();
    url.hash = 'marche';

    if (marketSearchController) {
      marketSearchController.abort();
    }
    const controller = new AbortController();
    marketSearchController = controller;
    marketResults.setAttribute('aria-busy', 'true');
    marketSearchStatus.textContent = 'Recherche en cours…';
    marketSearchStatus.hidden = false;

    try {
      const response = await fetch(url.href, { signal: controller.signal });
      if (!response.ok) {
        throw new Error(`La recherche a retourné le statut ${response.status}.`);
      }

      const html = await response.text();
      const page = new DOMParser().parseFromString(html, 'text/html');
      const nextResults = page.querySelector('[data-market-results]');
      if (!nextResults) {
        throw new Error('Les résultats de recherche sont introuvables.');
      }

      marketResults.innerHTML = nextResults.innerHTML;
      const nextCategories = page.querySelector('.category-strip');
      const currentCategories = document.querySelector('.category-strip');
      if (nextCategories && currentCategories) {
        currentCategories.replaceWith(nextCategories.cloneNode(true));
      }
      window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
      marketSearchStatus.hidden = true;
      marketSearchStatus.textContent = '';
    } catch (error) {
      if (error.name === 'AbortError') {
        return;
      }
      console.error('Échec de la recherche des produits.', error);
      marketSearchStatus.textContent = 'La recherche n’a pas abouti. Réessayez.';
      marketSearchStatus.hidden = false;
    } finally {
      if (marketSearchController === controller) {
        marketSearchController = null;
        marketResults.setAttribute('aria-busy', 'false');
      }
    }
  };

  const scheduleMarketSearch = () => {
    if (marketSearchController) {
      marketSearchController.abort();
    }
    window.clearTimeout(marketSearchTimer);
    marketSearchTimer = window.setTimeout(searchMarket, 250);
  };

  marketSearchForm.addEventListener('input', scheduleMarketSearch);
  marketSearchForm.addEventListener('change', scheduleMarketSearch);
  marketSearchForm.addEventListener('submit', (event) => {
    event.preventDefault();
    window.clearTimeout(marketSearchTimer);
    searchMarket();
  });
}

const orderQuantity = document.querySelector('[data-order-quantity]');
const orderTotal = document.querySelector('[data-order-total]');

if (orderQuantity && orderTotal) {
  const updateOrderTotal = () => {
    const quantity = Number.parseFloat(orderQuantity.value) || 0;
    const unitPrice = Number.parseFloat(orderQuantity.dataset.unitPrice) || 0;
    orderTotal.textContent = `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(quantity * unitPrice)} FC`;
  };
  orderQuantity.addEventListener('input', updateOrderTotal);
  updateOrderTotal();
}

const profilePhone = document.querySelector('[data-cd-phone]');
if (profilePhone) {
  profilePhone.addEventListener('input', () => {
    let digits = profilePhone.value.replace(/\D/g, '');
    if (digits.startsWith('243') && digits.length > 9) {
      digits = digits.slice(3);
    }
    profilePhone.value = digits.slice(0, 9);
  });
}

const workspaceDate = document.querySelector('[data-workspace-date]');
const workspaceTime = document.querySelector('[data-workspace-time]');
if (workspaceDate && workspaceTime) {
  const dateFormatter = new Intl.DateTimeFormat('fr-CD', {
    timeZone: 'Africa/Kinshasa',
    weekday: 'short',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
  const timeFormatter = new Intl.DateTimeFormat('fr-CD', {
    timeZone: 'Africa/Kinshasa',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
  });
  const updateWorkspaceClock = () => {
    const now = new Date();
    workspaceDate.textContent = dateFormatter.format(now);
    workspaceTime.textContent = timeFormatter.format(now);
    workspaceDate.dateTime = now.toISOString();
    workspaceTime.dateTime = now.toISOString();
  };
  updateWorkspaceClock();
  window.setInterval(updateWorkspaceClock, 1000);
}

const workspaceShell = document.querySelector('.workspace-shell');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const sidebarClose = document.querySelector('[data-sidebar-close]');

if (workspaceShell && sidebarToggle) {
  const setSidebarOpen = (open) => {
    workspaceShell.classList.toggle('sidebar-open', open);
    sidebarToggle.setAttribute('aria-expanded', String(open));
  };

  sidebarToggle.addEventListener('click', () => {
    setSidebarOpen(!workspaceShell.classList.contains('sidebar-open'));
  });
  sidebarClose.addEventListener('click', () => setSidebarOpen(false));
  workspaceShell.querySelectorAll('.workspace-nav-link').forEach((link) => {
    link.addEventListener('click', () => setSidebarOpen(false));
  });
}
