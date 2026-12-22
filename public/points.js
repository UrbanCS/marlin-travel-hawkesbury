const endpoint = new URL('./points.php', import.meta.url)
const statuses = { pending: 'À vérifier', approved: 'Approuvée', declined: 'Refusée', reversed: 'Points annulés' }
const dates = new Intl.DateTimeFormat('fr-CA', { dateStyle: 'medium', timeZone: 'America/Toronto' })
const number = n => n.toLocaleString('fr-CA')
const memberName = id => 'Membre nº ' + id
const amounts = n => number(n) + (n > 1 ? ' points' : ' point')

function el(tag, ...children) {
  const node = document.createElement(tag)
  node.append(...children)
  return node
}

function row(...children) {
  const node = el('div', ...children)
  node.className = 'lp-row'
  return node
}

function button(label, fn, kind = '') {
  const node = el('button', label)
  node.className = kind
  node.type = fn ? 'button' : 'submit'
  if (fn) node.onclick = fn
  return node
}

function field(label, options, cta, submit) {
  const input = Object.assign(el('input'), { required: true, autocomplete: 'off' }, options)
  const form = el('form', el('label', label, input), button(cta))
  form.onsubmit = event => {
    event.preventDefault()
    submit(input.value.trim())
  }
  return form
}

function mount(container, admin) {
  const panel = el('div')
  panel.className = 'loyalty'
  const message = el('div')
  message.setAttribute('role','status')
  let busy = false
  const home = admin ? 'manage' : 'account'

  async function request(action = home, fields = {}, success = '') {
    if (busy) return
    busy = true
    message.textContent = ''
    panel.setAttribute('aria-busy', 'true')
    try {
      const response = await fetch(endpoint, {
        method: 'POST', cache: 'no-store', credentials: 'same-origin',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ action, ...fields })
      })
      const data = await response.json()
      if (!response.ok) {
        if (response.status === 401) {
          if (admin) panel.replaceChildren(message)
          else paint({ enabled:true })
        }
        message.textContent = data.error || 'Veuillez réessayer.'
        message.className = 'lp-error'
      } else {
        paint(data)
        message.className = ''
        message.textContent = success
      }
    } catch {
      if (!panel.childElementCount) {
        if (!admin) return
        panel.replaceChildren(message, button('Réessayer', () => request()))
      }
      message.textContent = 'Connexion interrompue. Actualisez la page avant de réessayer.'
      message.className = 'lp-error'
    } finally {
      busy = false
      panel.removeAttribute('aria-busy')
      if (message.textContent && panel.isConnected && message.getBoundingClientRect().top < 0) {
        message.scrollIntoView({ block:'center' })
      }
    }
  }

  function paint(data) {
    if (admin) {
      panel.replaceChildren(row(el('h2','Points de fidélité'), button(data.enabled ? 'Suspendre' : 'Activer', () => {
        const question = data.enabled
          ? 'Suspendre l’accès aux points tout en conservant les soldes et les demandes ?'
          : 'Activer le programme et permettre aux membres de soumettre leurs factures ?'
        if (confirm(question)) request('toggle', { enabled: !data.enabled })
      }, data.enabled ? 'lp-secondary' : '')), message)
      if (!data.enabled) {
        panel.append(el('p','Le programme est désactivé. Définissez les règles d’attribution avec l’agence avant de l’activer. Les points sont accordés après vérification manuelle.'))
        return
      }
      manage(data)
    } else {
      if (!data.enabled) {
        panel.replaceChildren()
        return
      }
      panel.replaceChildren(row(el('h2','Mes points')), message)
      if (!data.member) {
        const link = el('a','Contactez l’agence')
        link.href = '#contact'
        panel.append(el('p','Vous n’avez pas de code ? ',link,' pour obtenir le vôtre.'),
          field('Code de membre', { type:'password', maxLength:65 }, 'Me connecter', code => request('enter', {code})))
        return
      }
      panel.firstChild.append(button('Déconnexion', () => request('leave'), 'lp-secondary'))
      const balance = el('div',el('span',memberName(data.member)),el('strong',amounts(data.balance)))
      balance.className = 'lp-balance'
      panel.append(balance, el('h3','Demander des points'),
        el('p','Entrez uniquement le numéro de votre facture. L’agence vérifiera votre achat avant de créditer les points.'),
        field('Numéro de facture', {type:'text', maxLength:40, minLength:2, placeholder:'Ex. FA-12345'}, 'Soumettre',
          invoice => request('claim',{invoice},'Votre demande a été transmise à l’agence.')),
        row(el('h3','Mes demandes'),button('Actualiser', () => request(), 'lp-secondary')))
    }
    const list = el('div')
    list.className = 'lp-list'
    for (const claim of data.claims) {
      const {state, member, points, invoice, created, id} = claim
      const caption = (admin ? memberName(member) + ' · ' : '') + dates.format(created * 1000)
      const item = el('div',el('div',el('strong','Facture ' + invoice), el('small',caption)))
      if (admin && state === 'pending') {
        item.append(field('Points à accorder', {type:'number', inputMode:'numeric', min:1, max:999999, step:1}, 'Approuver', value => {
          if (confirm('Avez-vous vérifié la facture ' + invoice + ' et le membre nº ' + member + ' ? Accorder ' + amounts(+value) + ' ?')) {
            request('approve', {id, points:+value, page:data.page},'Points accordés.')
          }
        }),button('Refuser', () => {
          if (confirm('Refuser la demande pour la facture ' + invoice + ' ?')) request('decline',{ id, page:data.page },'Demande refusée.')
        },'lp-secondary'))
      } else {
        const status = el('span',state === 'approved' ? '+ ' + amounts(points) : statuses[state])
        status.className = 'lp-status lp-' + state
        item.append(status)
        if (admin && state === 'approved') {
          item.append(button('Annuler les points', () => {
            if (confirm('Retirer ' + amounts(points) + ' du solde du membre nº ' + member + ' pour la facture ' + invoice + ' ?')) {
              request('reverse',{ id, history:true, page:data.page },'Points annulés.')
            }
          },'lp-secondary'))
        }
      }
      list.append(item)
    }
    if (!data.claims.length) list.append(el('p',admin && !data.history ? 'Aucune demande en attente.' : 'Aucune demande à afficher.'))
    panel.append(list)
    if (data.pages > 1) {
      const page = n => request(home,{ page:n, history:data.history })
      const links = row(el('small','Page ' + data.page + ' sur ' + data.pages))
      if (data.page > 1) links.prepend(button('Précédente',() => page(data.page-1),'lp-secondary'))
      if (data.page < data.pages) links.append(button('Suivante',() => page(data.page+1),'lp-secondary'))
      panel.append(links)
    }
  }

  function manage(data) {
    if (data.issued) {
      const code = el('code',data.issued.code)
      const privateBox = el('div',el('strong', memberName(data.issued.member)),code,
        el('p','Ce code confidentiel ne s’affiche qu’une fois. Remettez-le directement au membre et conservez son numéro dans son dossier à l’agence.'),
        button('Masquer le code',() => privateBox.remove(), 'lp-secondary'))
      privateBox.className = 'lp-secret'
      panel.append(privateBox)
    }
    const details = el('details',el('summary','Remplacer un code perdu'),
      el('p','Vérifiez l’identité du membre à l’aide de son dossier. Son ancien code cessera de fonctionner.'),
      field('Numéro de membre',{type:'number', inputMode:'numeric', min:1, step:1},'Remplacer', value => {
        if (confirm('Invalider le code du membre nº ' + value + ' et en émettre un nouveau ?')) request('rotate',{ member:+value })
      }))
    panel.append(row(el('strong',number(data.count) + (data.count>1?' membres':' membre')),
      button('Créer un membre',() => {
        if (confirm('Créer un compte de membre et générer un code confidentiel ?')) request('issue')
      })),details,
      row(el('h3','Demandes'),button('Actualiser', () => request('manage',{history:data.history, page:data.page}), 'lp-secondary')),
      row(button('En attente (' + data.pending + ')',() => request(),data.history ? 'lp-secondary':''),
        button('Historique',() => request('manage',{ history:true }),data.history ? '':'lp-secondary')))
    if (!data.history && data.pending) panel.append(el('p','Vérifiez que la facture est payée et correspond au numéro de membre avant d’attribuer des points.'))
  }

  container.replaceChildren(panel)
  return request()
}

export const mountPoints = element => mount(element, false)
export const mountAdminPoints = element => mount(element, true)
