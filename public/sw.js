const version='hawkesbury-1-4'
const files=['./','app.js?v=1.4','common.js','style.css?v=1.3','icons.svg','font.woff2','italic.woff2','manifest.webmanifest','points.js','points.css','img/logo.svg','img/hero.webp','img/beach.webp','img/cruise.webp','img/greece.webp','img/resort.webp','img/icon-64.png','img/icon-180.png','img/icon-192.png','img/icon-512.png']
const root=self.registration.scope
const assets=files.map(f=>new URL(f,root).href)
self.addEventListener('install',e=>e.waitUntil(caches.open(version).then(c=>c.addAll(files)).then(()=>self.skipWaiting())))
self.addEventListener('activate',e=>e.waitUntil((async()=>{
 for(const key of await caches.keys())if(key.startsWith('hawkesbury-')&&key!==version)await caches.delete(key)
 await self.clients.claim()
})()))
self.addEventListener('fetch',e=>{
 if(e.request.method!=='GET'||!assets.includes(e.request.url))return
 e.respondWith((async()=>{
 const cache=await caches.open(version)
 const cached=await cache.match(e.request)
 if(cached&&e.request.mode!=='navigate')return cached
 try{const res=await fetch(e.request);if(res.ok)await cache.put(e.request,res.clone());return res.ok||!cached?res:cached}
 catch{return cached||Response.error()}
 })())
})
// Conserver uniquement l'identifiant de la dernière alerte, hors du cache de version.
// Sérialiser les lectures et écritures pour ne pas rétablir le point après un clic.
let bellQueue=Promise.resolve()
function updateBell(action,token){
 bellQueue=bellQueue.then(async()=>{
  const cache=await caches.open('marlin-bell')
  const key=new URL('unread',root).href
  let current=await (await cache.match(key))?.text()
  if(action==='push'){
   await cache.put(key,new Response(token))
   current=token
  }else if(action==='read'&&current&&(!token||current===token)){
   await cache.delete(key)
   current=null
  }
  const windows=await self.clients.matchAll({type:'window'})
  for(const w of windows)w.postMessage({type:'bell:state',unread:Boolean(current)})
 }).catch(()=>{})
 return bellQueue
}
self.addEventListener('message',event=>{
 const type=event.data?.type
 if(type==='bell:read'||type==='bell:sync')event.waitUntil(updateBell(type.slice(5)))
})
self.addEventListener('push',event=>{
 let p={}
 try{p=event.data.json()||{}}catch{}
 const token=crypto.randomUUID?.()||Date.now()+'-'+Math.random()
 event.waitUntil(Promise.all([
  self.registration.showNotification(p.title||'Marlin Travel Hawkesbury',{body:p.body||'Découvrez les nouvelles de votre agence.',icon:'img/icon-192.png',badge:'img/icon-64.png',tag:'offre-'+p.id,data:{id:Number(p.id)||'',token}}),
  updateBell('push',token)
 ]))
})
self.addEventListener('notificationclick',event=>{
 event.notification.close()
 const {id,token}=event.notification.data||{}
 if(token)event.waitUntil(updateBell('read',token))
 const url=root+'#promotions'+(id?'/'+id:'')
 event.waitUntil((async()=>{
 const windows=await clients.matchAll({type:'window',includeUncontrolled:true})
 for(const w of windows)if(w.url.split('#')[0]===root&&'navigate' in w){try{await w.navigate(url);return await w.focus()}catch{}}
 return clients.openWindow(url)
 })())
})
