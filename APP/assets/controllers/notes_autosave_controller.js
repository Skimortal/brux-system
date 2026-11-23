import { Controller } from '@hotwired/stimulus';

/* Saves the notepad in the background a moment after typing stops, and when leaving the field. */
export default class extends Controller {
    static targets = ['field', 'status'];

    connect() {
        this.timer = null;
        this.saved = this.fieldTarget.value;
    }

    disconnect() {
        this.save();
    }

    changed() {
        this.status('Nicht gespeichert …');
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 1000);
    }

    async save(event) {
        event?.preventDefault();
        clearTimeout(this.timer);
        const text = this.fieldTarget.value;
        if (text === this.saved) {
            return;
        }
        this.status('Speichert …');
        try {
            const response = await fetch(this.element.action, {
                method: 'POST',
                body: new FormData(this.element),
                headers: { Accept: 'application/json' },
                keepalive: true,
            });
            if (!response.ok) throw new Error(String(response.status));
            const data = await response.json();
            this.saved = text;
            this.status(`Gespeichert · ${data.saved}`);
        } catch (e) {
            this.status('Speichern fehlgeschlagen. Bitte Seite neu laden.', true);
        }
    }

    status(text, error = false) {
        if (!this.hasStatusTarget) return;
        this.statusTarget.textContent = text;
        this.statusTarget.classList.toggle('is-error', error);
    }
}
