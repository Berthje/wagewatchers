(() => {
    const link = document.getElementById('continue')
    const choices = link.dataset.languages.split(',')
    const first = [...(navigator.languages || []), navigator.language]
        .map((value) => (value || '').toLowerCase().split('-')[0])
        .find((code) => choices.includes(code))
    if (first) link.pathname = link.pathname.replace(/^\/\w+\//, '/' + first + '/')
    if (location.hash === '#packages') link.hash = '#packages'
    location.replace(link.href)
})()
