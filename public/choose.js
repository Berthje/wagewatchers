(() => {
    const link = document.getElementById('continue')
    const choices = link.dataset.languages.split(',')
    const first = [...(navigator.languages || []), navigator.language]
        .map((value) => (value || '').toLowerCase().split('-')[0])
        .find((code) => choices.includes(code))
    location.replace(first ? link.pathname.replace(/^\/\w+\//, '/' + first + '/') : link.href)
})()
