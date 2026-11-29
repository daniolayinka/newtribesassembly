(() => {
  const labels = {new:'New',awaiting_member:'Awaiting your reply',resolved:'Resolved'};
  const time = value => new Intl.DateTimeFormat('en-GB',{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'}).format(new Date(value));
  async function api(host, path, body) {
    const response = await fetch(host.dataset.endpoint + path, {method:body ? 'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-WP-Nonce':host.dataset.nonce}, ...(body ? {body:JSON.stringify(body)} : {})});
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Connection interrupted. Please try again.');
    return data;
  }
  function bubbles(target, messages) {
    const last = messages.at(-1)?.id;
    if (target.dataset.last === String(last)) return;
    const nearBottom = target.scrollHeight - target.scrollTop - target.clientHeight < 90;
    const initial = !target.dataset.last;
    const nodes = messages.map(message => {
      const item = document.createElement('article'); item.className = 'nta-chat-bubble' + (message.mine ? ' is-mine' : '');
      const label = document.createElement('small'); label.textContent = `${message.mine ? 'You' : message.sender}${message.responder ? ' · Support' : ''} · ${time(message.at)}`;
      const text = document.createElement('p'); text.textContent = message.text;
      item.append(label,text); return item;
    });
    target.replaceChildren(...nodes); target.dataset.last = last;
    if (nearBottom || initial) target.scrollTop = target.scrollHeight;
  }
  const dialog = document.querySelector('[data-feedback-dialog]');
  if (dialog) {
    const form = dialog.querySelector('[data-feedback-form]'), output = dialog.querySelector('[data-feedback-result]');
    const invite = document.querySelector('[data-feedback-invite]'), contact = dialog.querySelector('[data-chat-contact]');
    const threadLink = dialog.querySelector('[data-chat-conversation]');
    const member = dialog.dataset.member === '1', contactPage = dialog.dataset.context === 'contact', storageKey = contactPage ? 'nta-contact-draft' : 'nta-feedback-draft';
    let event, busy = false, token = crypto.randomUUID(), thread = 0, autoAttempted = false;
    let prompted = new Set();
    const read = () => {try {return JSON.parse(sessionStorage.getItem(storageKey));} catch (_) {return null;}};
    const store = value => {try {sessionStorage.setItem(storageKey,JSON.stringify(value));} catch (_) {}};
    const save = () => {const old = read(); store({message:form.elements.message.value, token, event:old?.event || event?.id, title:old?.title || event?.title, occurrence:old?.occurrence || event?.occurrence, at:Date.now()});};
    function open() {
      invite.hidden = true; const draft = read();
      if (draft) {form.elements.message.value = draft.message; token = draft.token || token;}
      dialog.querySelector('[data-feedback-event]').textContent = draft?.title || event?.title || 'Current gathering';
      if (!dialog.open) dialog.showModal();
      if (!contactPage && event?.state !== 'live' && !thread) {contact.hidden = false; output.textContent = 'This stream has ended. Existing conversations remain available in My account. Your unsent draft is still here.';}
    }
    document.querySelectorAll('[data-open-feedback]').forEach(button => button.addEventListener('click',open));
    dialog.querySelector('[data-close-feedback]').addEventListener('click',()=>dialog.close());
    invite.querySelector('[data-dismiss-feedback]').addEventListener('click',()=>invite.hidden=true);
    form.addEventListener('input',save);
    contact.addEventListener('click',()=>{if(contactPage)return;const draft=read();if(draft)try{sessionStorage.setItem('nta-contact-draft',JSON.stringify({...draft,event:0,occurrence:'contact',title:'General enquiry',token:crypto.randomUUID(),message:`Regarding ${draft.title || 'the stream'}:\n\n${draft.message}`}));}catch(_){} });
    const mini = document.createElement('div'); mini.className='nta-chat-mini'; mini.hidden=true;
    mini.innerHTML='<div class="nta-chat-messages" role="log" aria-live="polite"></div><form class="nta-chat-reply"><label class="screen-reader-text" for="live-chat-reply">Your reply</label><textarea id="live-chat-reply" name="message" rows="2" maxlength="4000" placeholder="Write a reply…" required></textarea><button type="submit">Send reply →</button></form><p role="status" class="nta-chat-connection"></p>';
    dialog.append(mini);
    async function loadMini() {
      if (!thread || !dialog.open) return;
      try {const data=await api(dialog,`/conversations/${thread}`); bubbles(mini.querySelector('.nta-chat-messages'),data.messages); mini.querySelector('[role=status]').textContent=labels[data.conversation.status] || '';}
      catch(error) {mini.querySelector('[role=status]').textContent=error.message;}
    }
    let replyToken = crypto.randomUUID();
    mini.querySelector('form').addEventListener('submit',async e=>{
      e.preventDefault();const input=e.target.elements.message,button=e.target.querySelector('button');button.disabled=true;
      try {await api(dialog,`/conversations/${thread}`,{message:input.value,token:replyToken});input.value='';replyToken=crypto.randomUUID();await loadMini();}
      catch(error){mini.querySelector('[role=status]').textContent=error.message;}finally{button.disabled=false;}
    });
    async function send() {
      if (busy) return;
      save(); const draft=read() || {message:form.elements.message.value,token,event:event?.id,occurrence:event?.occurrence};
      if (!member) {
        const returnTo=new URL(location.href);returnTo.searchParams.set('feedback','1');
        const url=new URL('/sign-in/',location.origin);url.searchParams.set('return_to',returnTo.href);location.assign(url);return;
      }
      busy=true;const submit=form.querySelector('[type=submit]');submit.disabled=true;output.textContent='Sending your message…';
      try {
        const data=await api(dialog,'',{...draft,context:contactPage?'contact':'stream'}); thread=data.id;
        try {sessionStorage.removeItem(storageKey);} catch (_) {}
        form.hidden=true;mini.hidden=false;contact.hidden=true;
        dialog.querySelector('h2').textContent='Your conversation';
        threadLink.href=`/account/?conversation=${thread}`;threadLink.hidden=false;
        mini.prepend(threadLink);await loadMini();
      } catch(error) {output.textContent=error.message;contact.hidden=contactPage||event?.state==='live';submit.disabled=false;}
      finally {busy=false;}
    }
    form.addEventListener('submit',e=>{e.preventDefault();send();});
    function stream(detail) {
      event=detail;
      if(event.state!=='live') invite.hidden=true;
      else if(!prompted.has(event.occurrence)) {
        prompted.add(event.occurrence);setTimeout(()=>{if(event.state==='live'&&!dialog.open) invite.hidden=false;},90000);
      }
      if(member && read() && new URLSearchParams(location.search).has('feedback') && !autoAttempted) {
        autoAttempted=true;const url=new URL(location.href);url.searchParams.delete('feedback');history.replaceState(null,'',url);open();
        if(event.state==='live'||contactPage) send();
      }
    }
    window.addEventListener('nta:stream',({detail})=>stream(detail));
    if(contactPage) stream({state:'contact',id:0,title:'General enquiry',occurrence:'contact'});
    else try {stream(JSON.parse(document.querySelector('[data-nta-stream]').dataset.initial));}catch(_){}
    setInterval(()=>{if(!document.hidden)loadMini();},8000);
  }
  const inbox=document.querySelector('[data-conversations]');
  if(inbox) {
    const output=inbox.querySelector('[data-chat-status]'),list=inbox.querySelector('[data-chat-list]'),thread=inbox.querySelector('[data-chat-thread]');
    const support=inbox.dataset.support==='1', more=inbox.querySelector('[data-chat-more]');
    let entries=[],selected=Number(new URLSearchParams(location.search).get('conversation'))||0, replyToken=crypto.randomUUID(),loading=false,offset=0;
    function renderList() {
      const filter=inbox.querySelector('[data-chat-filter]')?.value || 'all';list.replaceChildren();
      const filtered=entries.filter(entry=>filter==='all'||(filter==='unread'&&entry.unread)||(filter==='mine'&&entry.assigned===Number(inbox.dataset.user))||entry.status===filter);
      filtered.forEach(entry=>{
        const button=document.createElement('button');button.type='button';button.className='nta-conversation-link';button.setAttribute('aria-current',String(entry.id===selected));
        const title=document.createElement('strong');title.textContent=entry.title;
        const name=document.createElement('span');name.textContent=support?entry.name:`${entry.reference} · ${labels[entry.status]||entry.status}`;
        const meta=document.createElement('small');meta.textContent=`${time(entry.at)}${entry.unread?' · Unread':''}`;
        button.append(title,name,meta);button.addEventListener('click',()=>{selected=entry.id;thread.hidden=true;const url=new URL(location.href);url.searchParams.set('conversation',selected);history.replaceState(null,'',url);loadThread();renderList();});list.append(button);
      });
      if(!filtered.length){const p=document.createElement('p');p.className='nta-inbox-empty';p.textContent='No conversations here yet.';list.append(p);}
    }
    async function loadList(append=false) {
      try{const data=await api(inbox,`/conversations?offset=${append?offset:0}`);if(append)entries.push(...data.filter(e=>!entries.some(v=>v.id===e.id)));else entries=[...data,...entries.slice(30).filter(e=>!data.some(v=>v.id===e.id))];offset=entries.length;more.hidden=data.length<30;renderList();output.textContent='';}
      catch(error){output.textContent=error.message;}
    }
    async function loadThread() {
      if(!selected||loading)return;loading=true;const id=selected;
      try{const data=await api(inbox,`/conversations/${id}`);if(id!==selected)return;
        thread.dataset.conversation=id;thread.hidden=false;inbox.querySelector('[data-chat-empty]').hidden=true;
        inbox.querySelector('[data-chat-title]').textContent=data.conversation.title;
        inbox.querySelector('[data-chat-reference]').textContent=`${data.conversation.reference} · ${support && data.conversation.status==='awaiting_member' ? 'Awaiting member' : labels[data.conversation.status]||''}`;
        inbox.querySelector('[data-chat-person]').textContent=support?`${data.conversation.name} · ${data.conversation.email||'No email connected'}`:'Support team';
        inbox.querySelector('[data-chat-event-date]').textContent=data.conversation.eventDate;
        const messages=inbox.querySelector('[data-chat-messages]');if(messages.dataset.thread!==String(id)){messages.dataset.last='';messages.dataset.thread=id;inbox.querySelector('[data-chat-reply]').reset();replyToken=crypto.randomUUID();}bubbles(messages,data.messages);
        const entry=entries.find(e=>e.id===id);if(entry)entry.unread=false;renderList();
        if(support&&!inbox.querySelector('.nta-thread-controls').contains(document.activeElement)) {inbox.querySelector('[data-chat-state]').value=data.conversation.status;inbox.querySelector('[data-chat-assignee]').value=data.conversation.assigned;}
        output.textContent='';
      }catch(error){output.textContent=error.message;}finally{loading=false;if(id!==selected)loadThread();}
    }
    inbox.querySelector('[data-chat-refresh]').addEventListener('click',async()=>{await loadList();await loadThread();});
    inbox.querySelector('[data-chat-filter]')?.addEventListener('change',renderList);
    more.addEventListener('click',()=>loadList(true));
    inbox.querySelector('[data-chat-reply]').addEventListener('submit',async e=>{
      e.preventDefault();if(Number(thread.dataset.conversation)!==selected)return;const input=e.target.elements.message,button=e.target.querySelector('button'),id=selected;button.disabled=true;
      try{await api(inbox,`/conversations/${id}`,{message:input.value,token:replyToken});if(selected===id)input.value='';replyToken=crypto.randomUUID();await loadThread();await loadList();}
      catch(error){output.textContent=error.message;}finally{button.disabled=false;}
    });
    if(support){api(inbox,'/responders').then(data=>{const select=inbox.querySelector('[data-chat-assignee]');data.forEach(user=>{const option=document.createElement('option');option.value=user.id;option.textContent=user.name;select.append(option);});loadThread();}).catch(error=>output.textContent=error.message);
      inbox.querySelector('[data-chat-manage]').addEventListener('click',async e=>{e.target.disabled=true;try{await api(inbox,`/conversations/${selected}/manage`,{assigned:Number(inbox.querySelector('[data-chat-assignee]').value),status:inbox.querySelector('[data-chat-state]').value});await loadList();await loadThread();}catch(error){output.textContent=error.message;}finally{e.target.disabled=false;}});
    }
    loadList().then(loadThread);setInterval(()=>{if(!document.hidden){loadList();loadThread();}},8000);
  }
})();
