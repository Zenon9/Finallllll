class InventoryAPI {
    constructor() {
        this.baseUrl = window.location.origin + window.location.pathname.replace(/[^\/]*$/, '');
    }

    async request(endpoint, method = 'GET', data = null) {
        const url = `${this.baseUrl}api.php?action=${endpoint}`;
        console.log('API Request:', { url, method, data });
        
        const options = {
            method,
            headers: {
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin'
        };

        if (data && (method === 'POST' || method === 'PUT')) {
            options.body = JSON.stringify(data);
        }

        try {
            const response = await fetch(url, options);
            
            console.log('API Response Status:', response.status);
            
            const responseText = await response.text();
            console.log('API Response Text:', responseText.substring(0, 200));
            
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (e) {
                console.error('JSON Parse Error:', e);
                throw new Error(`Invalid JSON response: ${responseText.substring(0, 100)}`);
            }
            
            if (!response.ok) {
                throw new Error(result.error || 'API request failed');
            }
            
            return result;
        } catch (error) {
            console.error('API Error:', error);
            this.showNotification(error.message, 'error');
            throw error;
        }
    }

    async getDashboardStats() {
        return this.request('dashboard_stats');
    }

    async getInventory(filters = {}) {
        const query = new URLSearchParams(filters).toString();
        return this.request(`get_inventory${query ? '&' + query : ''}`);
    }

    async addInventoryItem(itemData) {
        return this.request('add_inventory', 'POST', itemData);
    }

    async updateInventoryItem(id, updateData) {
        return this.request(`update_inventory&id=${id}`, 'POST', updateData);
    }

    async deleteInventoryItem(id) {
        return this.request(`delete_inventory&id=${id}`, 'POST');
    }

    async addStockTransaction(transactionData) {
        return this.request('add_stock_transaction', 'POST', transactionData);
    }

    async getComputers(filters = {}) {
        const query = new URLSearchParams(filters).toString();
        return this.request(`get_computers${query ? '&' + query : ''}`);
    }

    async addComputer(computerData) {
        return this.request('add_computer', 'POST', computerData);
    }

    async updateComputer(id, updateData) {
        return this.request(`update_computer&id=${id}`, 'POST', updateData);
    }

    async deleteComputer(id) {
        return this.request(`delete_computer&id=${id}`, 'POST');
    }

    async getMaintenanceTickets(filters = {}) {
        const query = new URLSearchParams(filters).toString();
        return this.request(`get_maintenance${query ? '&' + query : ''}`);
    }

    async addMaintenanceTicket(ticketData) {
        return this.request('add_maintenance', 'POST', ticketData);
    }

    async updateMaintenanceTicket(id, updateData) {
        return this.request(`update_maintenance&id=${id}`, 'POST', updateData);
    }

    async getTeamMembers(filters = {}) {
        const query = new URLSearchParams(filters).toString();
        return this.request(`get_team${query ? '&' + query : ''}`);
    }

    async addTeamMember(memberData) {
        return this.request('add_team_member', 'POST', memberData);
    }

    async updateTeamMember(id, updateData) {
        return this.request(`update_team_member&id=${id}`, 'POST', updateData);
    }

    async deleteTeamMember(id) {
        return this.request(`delete_team_member&id=${id}`, 'POST');
    }

    async generateReport(reportData) {
        return this.request('generate_report', 'POST', reportData);
    }
    async login(email, password) {
        return fetch(`${this.baseUrl}auth.php?action=login`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email, password })
        }).then(res => res.json());
    }

    async logout() {
        return fetch(`${this.baseUrl}auth.php?action=logout`, {
            method: 'POST'
        }).then(res => res.json());
    }

    async checkAuth() {
        return fetch(`${this.baseUrl}auth.php?action=check`, {
            method: 'POST'
        }).then(res => res.json());
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.innerHTML = `
            <span>${message}</span>
            <button class="notification-close">&times;</button>
        `;
        
        notification.querySelector('.notification-close').onclick = () => {
            notification.remove();
        };
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }

    formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
    }

    formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD'
        }).format(amount);
    }
}

const api = new InventoryAPI();

window.InventoryAPI = api;