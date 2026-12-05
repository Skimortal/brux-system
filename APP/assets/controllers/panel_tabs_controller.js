import { Controller } from '@hotwired/stimulus';

/*
 * Switches between the tabs of a calendar panel ("Vorstellung" / "Produktion"); the browser
 * remembers the last one. Sits on the tab bar; the panes are elements with data-pane in the panel.
 */
export default class extends Controller {
    static targets = ['tab'];

    get panes() {
        return [...(this.element.parentElement?.querySelectorAll('[data-pane]') ?? [])];
    }

    connect() {
        let stored = null;
        try {
            stored = localStorage.getItem('panel-tab');
        } catch (e) {
            // without storage every panel opens on its first tab
        }
        this.show(this.tabTargets.some((t) => t.dataset.tab === stored) ? stored : this.tabTargets[0]?.dataset.tab);
    }

    select(event) {
        const tab = event.currentTarget.dataset.tab;
        this.show(tab);
        try {
            localStorage.setItem('panel-tab', tab);
        } catch (e) {
            // see connect()
        }
    }

    show(tab) {
        this.tabTargets.forEach((t) => t.setAttribute('aria-selected', t.dataset.tab === tab ? 'true' : 'false'));
        this.panes.forEach((p) => { p.hidden = p.dataset.pane !== tab; });
    }
}
