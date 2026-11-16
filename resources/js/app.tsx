import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
void createInertiaApp({
 title: title => title + ' · Diamond Land',
 resolve: name => { const pages = import.meta.glob('./pages/**/*.tsx'); return pages['./pages/' + name + '.tsx']() as never; },
 setup({ el, App, props }) { createRoot(el).render(<App {...props} />); },
 progress: { color: '#006636' },
});
