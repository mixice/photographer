ready(() => {
    const clause = $('.clause')
    const sider = $('.sider')
    if (!clause) return

    // Logout is a CSRF-protected POST form submitted from the header icon
    const logoutForm = $('#logoutForm')
    if (logoutForm) {
        $('#logoutBtn')?.addEventListener('click', e => {
            e.preventDefault()
            logoutForm.submit()
        })
    }

    // tinymce never releases an instance by itself, and the router empties the panel before loading
    const killEditors = () => {
        const tm = window.tinymce
        if (!tm || !tm.get) return
        tm.get().forEach(ed => ed.remove())
    }

    // several rows may share one page, so highlight the clicked one
    const setActive = (url, target) => {
        const links = $$('.sider a[link]')
        const hit = (target && links.includes(target))
            ? target
            : links.find(a => {
                const v = a.getAttribute('link')
                return v && !v.includes('?') && v === url
            })
        $$('.sider fold-group').forEach(g => g.classList.remove('active'))
        links.forEach(a => a.classList.toggle('active', a === hit))
        if (!hit) return
        hit.closest('fold-group')?.classList.add('active')
    }

    // fragments are PHP endpoints: pass the route query and flag the request
    const loader = (key, qs) => fetch(key + '.php' + (qs ? '?' + qs : ''), {
        headers: { 'X-Admin-Fragment': '1' }
    }).then(res => {
        if (!res.ok) {
            const err = new Error(key + ' ' + res.status)
            err.status = res.status
            throw err
        }
        return res.text()
    })

    const router = Uigg.router({
        el: clause,
        default: 'home',
        cache: false,
        load: '',
        loader,
        title: (hash, key) => 'Admin - ' + key,
        before: killEditors
    })

    document.addEventListener('uigg:route', e => {
        setActive(e.detail.key, e.detail.target)
        if (e.detail.target && Uigg.isMobileView()) sider.style.display = 'none'
    })

    $$('.sider-toggle').forEach(el => {
        el.addEventListener('click', () => {
            sider.style.display = sider.offsetParent ? 'none' : 'block'
        })
    })

    // fragment scripts navigate and reload through this bridge
    window.adminRoute = {
        go: (key, qs = '') => router.go(key, qs),
        refresh: () => router.refresh(),
        // follow a server "key.php?query" redirect inside the shell
        to: href => {
            const [path, qs = ''] = String(href).split('?')
            const key = path.split('/').pop().replace(/\.php$/i, '')
            router.go(key, qs)
        }
    }
})
