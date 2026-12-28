(() => {
    try {
        const mode = localStorage.getItem('ww_appearance')
        if (mode === 'light' || mode === 'dark') document.documentElement.dataset.appearance = mode
    } catch { /* The system setting works without storage. */ }
})()
