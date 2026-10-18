/* A native page metabox. Sections use revisioned page meta; core owns text and publishing. */
(function (wp) {
  'use strict';
  const {createElement:h,Fragment,useState,useEffect,useRef,useContext,createContext}=wp.element;
  const {registerBlockType,createBlock}=wp.blocks;
  const {InnerBlocks,MediaUpload,MediaUploadCheck}=wp.blockEditor;
  const {Button,TextControl,TextareaControl,SelectControl,ToggleControl,Notice,Spinner,RangeControl,Modal}=wp.components;
  const {useSelect:nativeUseSelect,useDispatch:nativeUseDispatch}=wp.data;
  const LayoutContext=createContext(null);
  // This adapter reuses section fields without adding blocks to the content canvas.
  // Native edited page meta is the only layout source; no second editor store/provider.
  const rootId='codela-meta-layout';
  let cachedValue=null,cachedRoot=null;
  function layoutRoot(value){
    if(value===cachedValue&&cachedRoot)return cachedRoot;
    const parsed=value?wp.blocks.parse(value):[];
    const root=parsed.find(block=>block.name==='codela/page-layout')||createBlock('codela/page-layout');
    root.clientId=rootId;
    root.innerBlocks.forEach((block,index)=>{block.clientId=block.attributes.data?.id||'legacy-'+index;});
    cachedValue=value;cachedRoot=root;return root;
  }
  function layoutSelectors(value){
    const root=layoutRoot(value);
    return {getBlocks:id=>id===rootId?root.innerBlocks:[root],getBlockRootClientId:()=>rootId};
  }
  function useSelect(callback,deps=[]){
    const context=useContext(LayoutContext);
    return nativeUseSelect(select=>callback(name=>name==='core/block-editor'?layoutSelectors(context?context.value:(select('core/editor').getEditedPostAttribute('meta')||{})[config.metaKey]||''):select(name)),[context,...deps]);
  }
  function useDispatch(name){
    const context=useContext(LayoutContext);
    const actions=nativeUseDispatch(name==='core/block-editor'?'core/editor':name);
    if(name!=='core/block-editor')return actions;
    const change=operation=>{
      const meta=wp.data.select('core/editor').getEditedPostAttribute('meta')||{};
      const value=context?context.value:meta[config.metaKey]||'';
      // Parse a fresh tree for edits. Selectors never observe an in-place mutation.
      const root=wp.blocks.parse(wp.blocks.serialize(layoutRoot(value)))[0];
      root.clientId=rootId;root.innerBlocks.forEach((block,index)=>{block.clientId=block.attributes.data?.id||'legacy-'+index;});
      operation(root);
      const next=wp.blocks.serialize(root);
      if(context)context.setValue(next);else actions.editPost({meta:{...meta,[config.metaKey]:next}});
    };
    const move=(ids,delta)=>change(root=>{const index=root.innerBlocks.findIndex(b=>b.clientId===ids[0]),target=index+delta;if(index>=0&&target>=0&&target<root.innerBlocks.length){const [block]=root.innerBlocks.splice(index,1);root.innerBlocks.splice(target,0,block);}});
    return {
      updateBlockListSettings:()=>{},
      updateBlockAttributes:(id,attrs)=>change(root=>{const block=root.innerBlocks.find(b=>b.clientId===id);if(block)block.attributes={...block.attributes,...attrs};}),
      insertBlock:(block,index)=>change(root=>root.innerBlocks.splice(index,0,block)),
      removeBlock:id=>change(root=>{root.innerBlocks=root.innerBlocks.filter(b=>b.clientId!==id);}),
      moveBlocksUp:ids=>move(ids,-1),moveBlocksDown:ids=>move(ids,1),
      moveBlockToPosition:(id,from,to,index)=>change(root=>{const source=root.innerBlocks.findIndex(b=>b.clientId===id);if(source<0)return;const [block]=root.innerBlocks.splice(source,1);root.innerBlocks.splice(index,0,block);})
    };
  }
  const config=window.codelaPageSections||{};
  wp.hooks.addFilter('editor.MediaUpload','codela/page-layout',()=>wp.mediaUtils.MediaUpload);
  const names={hero:'Vitrin',categories:'Kategoriler',products:'Ürünler',promo:'Tanıtım'};
  const variants=config.variants||{hero:{showcase:'Vitrin'},categories:{grid:'Izgara'},products:{grid:'Ürünler'},promo:{split:'Metin + görsel'}};
  const sectionNames=Object.keys(names).map(type=>'codela/section-'+type);
  const uuid=()=>globalThis.crypto?.randomUUID?.()||'section-'+Date.now().toString(36)+'-'+Math.random().toString(36).slice(2);
  const defaults=(type)=>({schemaVersion:1,id:'',enabled:true,variant:Object.keys(variants[type])[0],title:'',description:'',...(type==='products'?{source:'new',category_id:0,limit:4,show_all:true}:{items:[]})});
  const fresh=type=>({...defaults(type),id:uuid()});
  const emptyItem=()=>({id:uuid(),enabled:true,image_id:0,mobile_image_id:0,term_id:0,title:'',subtitle:'',button_label:'',button_url:'',focal_x:50,focal_y:50});
  const field=(label,value,onChange,maxLength=100)=>h(TextControl,{label,value:value||'',onChange,maxLength});
  // Use core's real preview document: theme CSS, responsive media and Woo stay authoritative.
  function LayoutPreview({disabled}) {
    const [open,setOpen]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[preview,setPreview]=useState(null),[device,setDevice]=useState('mobile');
    const pending=useRef(false),generation=useRef(0);
    useEffect(()=>()=>{generation.current++;},[]);
    const close=()=>{generation.current++;setOpen(false);setPreview(null);};
    const connectFrame=event=>{
      // Keyboard events do not bubble out of an iframe to the native Modal.
      try {
        const doc=event.currentTarget.contentDocument;
        doc?.addEventListener('keydown',key=>{
          if(key.key==='Escape'&&!key.defaultPrevented&&!doc.querySelector('dialog[open]')){
            key.preventDefault();close();
          }
        });
        event.currentTarget.dataset.cdlPreviewReady='1';
      } catch(e) { /* Cross-origin preview filters retain the native close button/new-tab link. */ }
    };
    const refresh=async()=>{
      if(pending.current)return;
      const editor=wp.data.select('core/editor');
      setOpen(true);setError('');
      if(disabled||editor.isPostSavingLocked()||editor.isPostLocked()||editor.isSavingPost()||!editor.isEditedPostSaveable()){
        setError('Önizlemeden önce bölüm hatalarını düzeltin ve kayıt işleminin bitmesini bekleyin.');return;
      }
      const request=++generation.current;
      pending.current=true;setBusy(true);setPreview(null);
      try {
        const actions=wp.data.dispatch('core/editor');
        // Match core preview behavior: drafts save as drafts, published pages use an autosave.
        const status=editor.getEditedPostAttribute('status');
        if(['draft','auto-draft'].includes(status))await actions.savePost({isPreview:true});
        else await actions.autosave({isPreview:true});
        const saved=wp.data.select('core/editor');
        if(saved.didPostSaveRequestFail())throw new Error('save');
        const link=saved.getEditedPostPreviewLink();
        if(!link)throw new Error('link');
        const url=new URL(link,window.location.href);
        if(!['http:','https:'].includes(url.protocol))throw new Error('link');
        if(request===generation.current)setPreview({url:url.href,key:request});
      } catch(e) {
        if(request===generation.current)setError('Önizleme hazırlanamadı. WordPress kayıt uyarısını kontrol edip tekrar deneyin.');
      } finally {pending.current=false;setBusy(false);}
    };
    return h(Fragment,null,
      h(Button,{variant:'secondary',disabled:disabled||busy,onClick:refresh},'Gerçek önizleme'),
      open&&h(Modal,{title:'Sayfa önizlemesi',className:'cdl-layout-preview-modal',onRequestClose:close},
        h('div',{className:'cdl-layout-actions'},
          h(Button,{isPressed:device==='mobile',onClick:()=>setDevice('mobile')},'Mobil'),
          h(Button,{isPressed:device==='desktop',onClick:()=>setDevice('desktop')},'Masaüstü'),
          h(Button,{variant:'secondary',disabled:busy,onClick:refresh},'Önizlemeyi yenile')),
        h('p',{className:'cdl-layout-help'},'Son değişiklikler taslak önizlemesine kaydedilir. Düzenledikten sonra önizlemeyi yenileyin.'),
        busy&&h('div',{role:'status'},h(Spinner),'Önizleme hazırlanıyor…'),
        error&&h(Notice,{status:'error',isDismissible:false},error),
        preview&&h('div',{className:'cdl-layout-preview-viewport','data-device':device},
          h('iframe',{key:preview.key,src:preview.url,title:'Gerçek sayfa önizlemesi',className:'cdl-layout-preview-frame',onLoad:connectFrame})),
        preview&&h('p',null,h('a',{href:preview.url,target:'_blank',rel:'noopener'},'Yeni sekmede aç'))));
  }
  function ImageField({id,onChange,label}) {
    const [image,setImage]=useState(null);
    useEffect(()=>{let active=true;if(!id){setImage(null);return;}wp.apiFetch({path:'/wp/v2/media/'+id}).then(media=>{if(active)setImage(media);}).catch(()=>{if(active)setImage(null);});return()=>{active=false;};},[id]);
    return h('div',{className:'cdl-layout-media'},h('span',{className:'cdl-layout-label'},label),image&&h('img',{src:image.media_details?.sizes?.thumbnail?.source_url||image.source_url,alt:'',loading:'lazy'}),h(MediaUploadCheck,null,h(MediaUpload,{allowedTypes:['image'],value:id,onSelect:media=>onChange(media.id),render:({open})=>h(Button,{variant:'secondary',onClick:open},id?'Görseli değiştir':'Görsel seç')})),!!id&&h(Button,{variant:'tertiary',onClick:()=>onChange(0)},'Kaldır'));
  }
  function CategoryField({value,onChange,label='Kategori',allowAll=true}) {
    const [query,setQuery]=useState(''),[page,setPage]=useState(1),[terms,setTerms]=useState([]),[selected,setSelected]=useState(''),[loading,setLoading]=useState(false),[error,setError]=useState('');
    useEffect(()=>{const controller=new AbortController();setLoading(true);setError('');
      const timer=setTimeout(()=>{wp.apiFetch({path:'/codela/v1/page-categories?search='+encodeURIComponent(query)+'&page='+page,signal:controller.signal}).then(data=>{setTerms(data);setLoading(false);}).catch(e=>{if(e.name!=='AbortError'){setError('Kategoriler yüklenemedi. Tekrar arayın.');setLoading(false);}});},200);
      return()=>{clearTimeout(timer);controller.abort();};
    },[query,page]);
    useEffect(()=>{let active=true;if(!value){setSelected('');return;}wp.apiFetch({path:'/codela/v1/page-categories?include='+value}).then(data=>{if(active)setSelected(data[0]?.name||'Silinmiş kategori #'+value);}).catch(()=>{});return()=>{active=false;};},[value]);
    return h('fieldset',{className:'cdl-layout-category'},h('legend',null,label),h('p',{className:'cdl-layout-help'},value?selected:(allowAll?'Tüm kategoriler':'Kategori seçilmedi')),field('Kategori ara',query,v=>{setQuery(v);setPage(1);},80),loading?h(Spinner):h(Fragment,null,error&&h('p',{role:'alert'},error),h('div',{className:'cdl-layout-options'},allowAll&&h(Button,{variant:!value?'primary':'secondary',onClick:()=>onChange(0)},'Tümü'),terms.map(term=>h(Button,{key:term.id,variant:value===term.id?'primary':'secondary',onClick:()=>{onChange(term.id);setSelected(term.name);}},term.name+(term.parent?' · alt kategori':'')))),h('div',{className:'cdl-layout-actions'},h(Button,{disabled:page<=1,onClick:()=>setPage(page-1)},'Önceki'),h('span',null,'Sayfa '+page),h(Button,{disabled:terms.length<20,onClick:()=>setPage(page+1)},'Sonraki'))));
  }
  function ItemEditor({item,type,onChange,onMove,onRemove,index,total}) {
    const [open,setOpen]=useState(!item.image_id&&!item.term_id),patch=(key,value)=>onChange({...item,[key]:value});
    return h('div',{className:'cdl-layout-item'},h('div',{className:'cdl-layout-actions'},h(Button,{'aria-expanded':open,onClick:()=>setOpen(!open)},(index+1)+'. '+(item.title||names[type]+' öğesi')),h(Button,{label:'Öğeyi yukarı taşı',disabled:index===0,onClick:()=>onMove(-1)},'↑'),h(Button,{label:'Öğeyi aşağı taşı',disabled:index===total-1,onClick:()=>onMove(1)},'↓'),h(Button,{isDestructive:true,onClick:onRemove},'Sil')),open&&h('div',{className:'cdl-layout-fields'},h(ToggleControl,{label:'Öğeyi göster',checked:item.enabled!==false,onChange:v=>patch('enabled',v)}),type==='categories'&&h(CategoryField,{label:'Bağlanacak kategori',value:item.term_id||0,onChange:v=>patch('term_id',v),allowAll:false}),h(ImageField,{label:type==='categories'?'Kategori görseli · boşsa kategori görseli kullanılır':'Görsel',id:item.image_id||0,onChange:v=>patch('image_id',v)}),h(ImageField,{label:'Mobil görsel · isteğe bağlı',id:item.mobile_image_id||0,onChange:v=>patch('mobile_image_id',v)}),field('Başlık',item.title,v=>patch('title',v)),h(TextareaControl,{label:'Alt metin',value:item.subtitle||'',maxLength:300,onChange:v=>patch('subtitle',v)}),type!=='categories'&&h(Fragment,null,field('Buton metni · isteğe bağlı',item.button_label,v=>patch('button_label',v),40),field('Bağlantı · /koleksiyon/ veya https://…',item.button_url,v=>patch('button_url',v),2048)),h(RangeControl,{label:'Görsel odağı · yatay',value:item.focal_x??50,min:0,max:100,onChange:v=>patch('focal_x',v)}),h(RangeControl,{label:'Görsel odağı · dikey',value:item.focal_y??50,min:0,max:100,onChange:v=>patch('focal_y',v)})));
  }
  function AddSection({rootId,index,hasHero,count}) {
    const [open,setOpen]=useState(false);const {insertBlock}=useDispatch('core/block-editor');
    return h('div',{className:'cdl-layout-add'},h(Button,{variant:'secondary',disabled:count>=10,onClick:()=>setOpen(!open),'aria-expanded':open},count>=10?'10 bölüm sınırına ulaşıldı':'+ Bölüm ekle'),open&&h('div',{className:'cdl-layout-type-picker'},Object.entries(names).map(([type,label])=>h(Button,{key:type,disabled:type==='hero'&&hasHero,onClick:()=>{insertBlock(createBlock('codela/section-'+type,{data:fresh(type)}),type==='hero'?0:index,rootId);setOpen(false);}},h('span',{className:'cdl-layout-type-icon','data-type':type,'aria-hidden':true}),h('strong',null,label),h('small',null,{hero:'Fotoğraf ağırlıklı üst vitrin',categories:'6 farklı kategori yerleşimi',products:'Yeni ürünler veya çok satanlar',promo:'4 farklı tanıtım yerleşimi'}[type])))));
  }
  function LayoutEdit({clientId}) {
    const blocks=useSelect(select=>select('core/block-editor').getBlocks(clientId),[clientId]);
    const {updateBlockAttributes,updateBlockListSettings}=useDispatch('core/block-editor');const {lockPostSaving,unlockPostSaving}=useDispatch('core/editor');
    // Declare the native child container without mounting an InnerBlocks canvas.
    useEffect(()=>{updateBlockListSettings(clientId,{allowedBlocks:sectionNames,templateLock:false});},[clientId]);
    const count=blocks.length,heroes=blocks.filter(b=>b.name==='codela/section-hero');
    const products=blocks.reduce((n,b)=>n+(b.name==='codela/section-products'&&b.attributes.data?.enabled!==false?(b.attributes.data?.limit||4):0),0);
    const invalid=count>10?'En fazla 10 bölüm kullanabilirsiniz.':products>48?'Hız bütçesi aşıldı: en fazla 48 ürün gösterilebilir.':heroes.length>1||heroes.length&&blocks[0].name!=='codela/section-hero'?'Tek vitrin olmalı ve ilk sırada bulunmalı.':'';
    useEffect(()=>{if(config.classic){const input=document.getElementById('codela-page-layout-value');const form=document.getElementById('post');const check=event=>{if(invalid){event.preventDefault();document.getElementById('codela-page-layout').scrollIntoView({block:'center'});}};form?.addEventListener('submit',check);return()=>form?.removeEventListener('submit',check);}const key='codela-layout-'+clientId;if(invalid)lockPostSaving(key);else unlockPostSaving(key);return()=>unlockPostSaving(key);},[invalid,clientId]);
    useEffect(()=>{const ids=new Set();blocks.forEach(block=>{const data=block.attributes.data||{};if(!data.id||ids.has(data.id)){const id=uuid();updateBlockAttributes(block.clientId,{data:{...fresh(block.name.replace('codela/section-','')),...data,id}});ids.add(id);}else ids.add(data.id);});},[blocks.map(b=>b.clientId+':'+b.attributes.data?.id).join('|')]);
    const props={className:'cdl-page-layout-editor'};
    return h('div',props,h('div',{className:'cdl-layout-heading'},h('div',null,h('h2',null,'Bölümler'),h('p',null,count+' / 10 bölüm · '+products+' / 48 ürün')),h('div',{className:'cdl-layout-actions'},h('span',{className:'cdl-layout-scope'},'Bu sayfaya özel'),!config.classic&&h(LayoutPreview,{disabled:!!invalid}))),!config.supported&&h(Notice,{status:'warning',isDismissible:false},'Etkin tema Codela görünümlerini desteklemiyor. İçerik korunur; temel görünüm kullanılır.'),invalid&&h(Notice,{status:'error',isDismissible:false},invalid),!count&&h('p',null,'Bölüm ekleyin; görünümünü ve içeriğini seçin. Tutamaktan sürükleyin veya yukarı/aşağı düğmelerini kullanın.'),h(Fragment,null,blocks.map(block=>h(SectionEdit,{key:block.clientId,clientId:block.clientId,type:block.name.replace('codela/section-',''),attributes:block.attributes,setAttributes:attrs=>updateBlockAttributes(block.clientId,attrs)})),h(AddSection,{rootId:clientId,index:count,count,hasHero:heroes.length>0})));
  }
  function SectionEdit({attributes,setAttributes,clientId,type}) {
    const [open,setOpen]=useState(false),[removed,setRemoved]=useState(null),heading=useRef();
    const data={...defaults(type),...attributes.data};const patch=(key,value)=>setAttributes({data:{...data,[key]:value}});
    const info=useSelect(select=>{const editor=select('core/block-editor'),root=editor.getBlockRootClientId(clientId),siblings=editor.getBlocks(root);return{root,siblings,index:siblings.findIndex(b=>b.clientId===clientId)};},[clientId]);
    const {moveBlocksUp,moveBlocksDown,insertBlock,removeBlock,moveBlockToPosition}=useDispatch('core/block-editor');
    const index=info.index,count=info.siblings.length,hasHero=info.siblings.some(b=>b.name==='codela/section-hero');
    const move=direction=>{(direction<0?moveBlocksUp:moveBlocksDown)([clientId],info.root);requestAnimationFrame(()=>heading.current?.focus());};
    const items=data.items||[],updateItems=next=>patch('items',next);
    const moveItem=(i,d)=>{const next=[...items];[next[i],next[i+d]]=[next[i+d],next[i]];updateItems(next);};
    const duplicate=()=>{const next={...data,id:uuid(),...(type!=='products'?{items:items.map(item=>({...item,id:uuid()}))}:{})};insertBlock(createBlock('codela/section-'+type,{data:next}),index+1,info.root);};
    const props={className:'cdl-section-editor'+(data.enabled===false?' is-disabled':''),'data-section-id':clientId,
      onDragOver:event=>{if(type!=='hero')event.preventDefault();},
      onDrop:event=>{event.preventDefault();const source=event.dataTransfer.getData('application/x-codela-section');const sibling=info.siblings.find(b=>b.clientId===source);if(type==='hero'||!sibling||sibling.name==='codela/section-hero'||source===clientId)return;moveBlockToPosition(source,info.root,info.root,index);}
    };
    return h('div',props,h('div',{className:'cdl-section-summary'},h(Button,{className:'cdl-layout-drag',label:'Bölümü sürükle',draggable:type!=='hero',disabled:type==='hero',onDragStart:event=>{event.dataTransfer.setData('application/x-codela-section',clientId);event.dataTransfer.effectAllowed='move';}},'⋮⋮'),h('span',{className:'cdl-layout-type-icon','data-type':type,'aria-hidden':true}),h(Button,{ref:heading,onClick:()=>setOpen(!open),'aria-expanded':open,className:'cdl-section-title'},h('strong',null,data.title||names[type]),h('small',null,names[type]+' · '+(variants[type][data.variant]||'Desteklenmeyen görünüm')+(data.enabled===false?' · Gizli':'')),h('span',{className:'cdl-layout-expand', 'aria-hidden':true},open?'▴':'›')),open&&h('div',{className:'cdl-layout-actions cdl-layout-section-actions'},h(Button,{label:'Bölümü yukarı taşı',disabled:type==='hero'||index<=(hasHero?1:0),onClick:()=>move(-1)},'↑'),h(Button,{label:'Bölümü aşağı taşı',disabled:type==='hero'||index===count-1,onClick:()=>move(1)},'↓'),h(Button,{label:data.enabled===false?'Bölümü göster':'Bölümü gizle',onClick:()=>patch('enabled',data.enabled===false)},data.enabled===false?'Göster':'Gizle'),h(Button,{disabled:type==='hero'||count>=10,onClick:duplicate},'Çoğalt'),h(Button,{isDestructive:true,onClick:()=>removeBlock(clientId)},'Sil'))),h('div',{className:'cdl-layout-variant-preview','data-type':type,'data-variant':data.variant,'aria-label':'Yerleşim önizlemesi'},Array.from({length:type==='products'?4:type==='categories'?3:1},(_,i)=>h('span',{key:i}))),open&&h('div',{className:'cdl-layout-fields'},h(SelectControl,{label:'Görünüm',value:data.variant,options:Object.entries(variants[type]).map(([value,label])=>({value,label})),onChange:v=>patch('variant',v)}),type!=='hero'&&field('Bölüm başlığı',data.title,v=>patch('title',v)),type!=='hero'&&h(TextareaControl,{label:'Bölüm açıklaması · isteğe bağlı',value:data.description,maxLength:300,onChange:v=>patch('description',v)}),type==='products'?h(Fragment,null,h(SelectControl,{label:'Ürün seçimi',value:data.source,options:[{value:'new',label:'Yeni ürünler'},{value:'best_sellers',label:'Çok satanlar'}],onChange:v=>patch('source',v)}),h(CategoryField,{value:data.category_id,onChange:v=>patch('category_id',v)}),h(SelectControl,{label:'Ürün adedi',value:String(data.limit),options:[4,8,12].map(n=>({value:String(n),label:String(n)})),onChange:v=>patch('limit',Number(v))}),h(ToggleControl,{label:'Tümünü gör bağlantısı',checked:data.show_all,onChange:v=>patch('show_all',v)}),h('p',{className:'cdl-layout-help'},'Canlı fiyat, stok ve kartlar WooCommerce tarafından oluşturulur. Gerçek görünüm için sayfayı önizleyin.')):h(Fragment,null,h('p',{className:'cdl-layout-help'},type==='hero'?'Fotoğraf ana odaktır. Kısa başlık ve alt metin kullanın; buton isteğe bağlıdır.':'Görünümü değiştirdiğinizde içerikleriniz korunur.'),items.map((item,i)=>h(ItemEditor,{key:item.id,item,type,index:i,total:items.length,onChange:next=>updateItems(items.map((v,j)=>j===i?next:v)),onMove:d=>moveItem(i,d),onRemove:()=>{setRemoved({item,index:i});updateItems(items.filter((_,j)=>j!==i));}})),removed&&h(Notice,{status:'info',onRemove:()=>setRemoved(null)},'Öğe silindi. ',h(Button,{onClick:()=>{const next=[...items];next.splice(removed.index,0,removed.item);updateItems(next);setRemoved(null);}},'Geri al')),h(Button,{variant:'secondary',disabled:items.length>=(type==='categories'?12:8),onClick:()=>updateItems([...items,emptyItem()])},type==='categories'?'+ Kategori ekle':'+ Görsel ekle'))));
  }
  function LegacyLayoutNotice(){
    return h(Notice,{status:'info',isDismissible:false},'Mevcut Codela düzenini içerik alanının altındaki Codela Sayfa Yerleşimi paneline taşıyabilirsiniz.');
  }
  registerBlockType('codela/page-layout',{apiVersion:3,title:'Codela Sayfa Düzeni',icon:'layout',category:'design',attributes:{schemaVersion:{type:'integer',default:1}},supports:{html:false,reusable:false,multiple:false,inserter:false,customClassName:false},edit:LegacyLayoutNotice,save:()=>h(InnerBlocks.Content)});
  Object.keys(names).forEach(type=>registerBlockType('codela/section-'+type,{apiVersion:3,title:names[type],icon:'screenoptions',category:'design',parent:['codela/page-layout'],attributes:{data:{type:'object',default:{}}},supports:{html:false,reusable:false,inserter:false,customClassName:false},edit:()=>null,save:()=>null}));

  function PagePanel(){
    const state=nativeUseSelect(select=>{const editor=select('core/editor'),blocks=select('core/block-editor').getBlocks();return{ready:!!editor.getCurrentPostId(),legacy:blocks.filter(b=>b.name==='codela/page-layout'),value:(editor.getEditedPostAttribute('meta')||{})[config.metaKey]||''};},[]);
    const actions=nativeUseDispatch('core/editor');
    if(!state.ready)return h('p',{role:'status'},'Sayfa hazırlanıyor…');
    if(state.legacy.length){
      return h(Notice,{status:'info',isDismissible:false},'Bu sayfanın önceki Codela düzeni metin alanında kayıtlı. Düzeni alt panele taşıyabilirsiniz; diğer metin ve bloklar korunur. Kaydet/Güncelle ile işlemi tamamlayın.',
        h(Button,{variant:'secondary',disabled:state.legacy.length!==1||!!state.value,onClick:()=>{
          const blocks=wp.data.select('core/block-editor').getBlocks();
          const current=wp.data.select('core/editor').getEditedPostAttribute('meta')||{};
          // One native edit groups content and meta, so undo/revision restores both.
          actions.editPost({content:wp.blocks.serialize(blocks.filter(block=>block.clientId!==state.legacy[0].clientId)),meta:{...current,[config.metaKey]:wp.blocks.serialize(state.legacy[0])}});
        }},'Mevcut düzeni alt panele taşı'));
    }
    return h(Fragment,null,h('p',{className:'cdl-layout-help'},'Sayfanın metin içeriğinden bağımsızdır. Değişiklikler WordPress Kaydet/Güncelle düğmesiyle kaydedilir.'),h(LayoutEdit,{clientId:rootId}));
  }
  function ClassicPanel(){
    const input=document.getElementById('codela-page-layout-value');
    const [value,setValue]=useState(input?.value||'');
    const [legacy,setLegacy]=useState(()=>wp.blocks.parse(document.getElementById('content')?.value||'').find(block=>block.name==='codela/page-layout'));
    const update=next=>{if(input)input.value=next;setValue(next);window.jQuery?.('#post').trigger('change');};
    if(legacy)return h(Notice,{status:'info',isDismissible:false},'Mevcut Codela düzenini alt panele taşıyın; ardından sayfayı güncelleyin.',h(Button,{variant:'secondary',disabled:!!value,onClick:()=>{
      const textarea=document.getElementById('content'),editor=window.tinymce?.get('content');if(editor)editor.save();
      const blocks=wp.blocks.parse(textarea.value),root=blocks.find(block=>block.name==='codela/page-layout');if(!root)return;
      const text=wp.blocks.serialize(blocks.filter(block=>block.clientId!==root.clientId));textarea.value=text;editor?.setContent(text);update(wp.blocks.serialize(root));setLegacy(null);
    }},'Mevcut düzeni alt panele taşı'));
    return h(LayoutContext.Provider,{value:{value,setValue:update}},h('p',{className:'cdl-layout-help'},'Değişiklikler sayfanın Kaydet/Güncelle düğmesiyle kaydedilir. Önizleme için WordPress Önizle düğmesini kullanın.'),h(LayoutEdit,{clientId:rootId}));
  }
  function mount(){
    const node=document.getElementById('codela-page-layout-app');
    if(!node||node.dataset.mounted)return false;
    node.dataset.mounted='1';
    const app=h(wp.components.SlotFillProvider,null,h(config.classic?ClassicPanel:PagePanel),h(wp.components.Popover.Slot));
    if(wp.element.createRoot)wp.element.createRoot(node).render(app);else wp.element.render(app,node);
    return true;
  }
  if(!mount()){
    const observer=new MutationObserver(()=>{if(mount())observer.disconnect();});
    observer.observe(document.body,{childList:true,subtree:true});
    window.addEventListener('pagehide',()=>observer.disconnect(),{once:true});
  }
})(window.wp);
