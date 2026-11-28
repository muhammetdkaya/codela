/* A native page metabox. Sections use revisioned page meta; core owns text and publishing. */
(function (wp) {
  'use strict';
  const {createElement:h,Fragment,useState,useEffect,useRef,useContext,createContext}=wp.element;
  const {registerBlockType,createBlock}=wp.blocks;
  const {InnerBlocks,MediaUpload,MediaUploadCheck}=wp.blockEditor;
  const {Button,TextControl,TextareaControl,SelectControl,ToggleControl,Notice,Spinner,RangeControl}=wp.components;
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
      // Copy only the mutable block/attribute containers. Field handlers replace data
      // immutably; unchanged sections/items retain their references. No parse/serialize round-trip.
      const current=layoutRoot(value);
      const root={...current,innerBlocks:current.innerBlocks.map(block=>({...block,attributes:{...block.attributes}}))};
      operation(root);
      const next=wp.blocks.serialize(root);
      cachedValue=next;cachedRoot=root;
      if(context)context.setValue(next);else actions.editPost({meta:{...meta,[config.metaKey]:next}});
    };
    const move=(ids,delta)=>change(root=>{const index=root.innerBlocks.findIndex(b=>b.clientId===ids[0]),target=index+delta;if(index>=0&&target>=0&&target<root.innerBlocks.length){const [block]=root.innerBlocks.splice(index,1);root.innerBlocks.splice(target,0,block);}});
    return {
      updateBlockListSettings:()=>{},
      updateBlockAttributes:(id,attrs)=>change(root=>{const block=root.innerBlocks.find(b=>b.clientId===id);if(block)block.attributes={...block.attributes,...attrs};}),
      insertBlocks:(blocks,index)=>change(root=>{root.innerBlocks.splice(index,0,...blocks.map(block=>({...block,clientId:block.attributes.data.id})));}),
      insertBlock:(block,index)=>change(root=>{block={...block,clientId:block.attributes.data.id};root.innerBlocks.splice(index,0,block);}),
      removeBlock:id=>change(root=>{root.innerBlocks=root.innerBlocks.filter(b=>b.clientId!==id);}),
      moveBlocksUp:ids=>move(ids,-1),moveBlocksDown:ids=>move(ids,1),
      moveBlockToPosition:(id,from,to,index)=>change(root=>{const source=root.innerBlocks.findIndex(b=>b.clientId===id);if(source<0)return;const [block]=root.innerBlocks.splice(source,1);root.innerBlocks.splice(index,0,block);})
    };
  }
  const config=window.codelaPageSections||{};
  wp.hooks.addFilter('editor.MediaUpload','codela/page-layout',()=>wp.mediaUtils.MediaUpload);
  const names={hero:'Vitrin',categories:'Kategoriler',products:'Ürünler',promo:'Tanıtım',story:'Görsel + metin',info:'Bilgi kartları',contact:'İletişim bilgileri','agency-cards':'Kartlı Vitrin','agency-scroll':'Eski Karşılama','agency-studio':'Studio Karşılama','agency-bento':'Bento Hizmetler','agency-about':'Hakkımızda · Kısa','agency-detail':'Hizmet Detayı','agency-contact-bento':'İletişim Bento','agency-project':'Proje Başlat','agency-services':'Hizmet Vitrini','agency-process':'Çalışma Süreci'};
  const agencyTypes=['agency-cards','agency-scroll','agency-studio','agency-services','agency-bento','agency-about','agency-detail','agency-contact-bento','agency-project','agency-process'];
  // Retired sections stay registered for existing content but cannot be newly inserted.
  const retiredAgencyInsertTypes=['agency-cards','agency-scroll','agency-services','agency-process'];
  const variants={story:{'image-left':'Görsel solda','image-right':'Görsel sağda'},info:{grid:'Kartlar'},contact:{grid:'İletişim bilgileri'},'agency-cards':{cardswap:'Kartlı Vitrin'},'agency-scroll':{scroll3d:'Minimal Karşılama'},'agency-studio':{studio:'Studio Karşılama'},'agency-bento':{bento:'Bento Hizmetler'},'agency-about':{compact:'Kısa Hakkımızda'},'agency-contact-bento':{bento:'İletişim Bento'},'agency-project':{flow:'İki Adımlı Proje Başlat'},'agency-detail':{web:'Web Tasarım',commerce:'E-Ticaret',software:'Özel Yazılım',support:'Optimizasyon / Destek'},'agency-services':{carousel:'Hizmet Vitrini'},'agency-process':{steps:'Çalışma Süreci'},...(config.variants||{hero:{showcase:'Vitrin'},categories:{grid:'Izgara'},products:{grid:'Ürünler'},promo:{split:'Metin + görsel'}})};
  // Neutral vector previews share a visual language; no screenshots, fonts or extra image requests.
  function SectionPreview({type,variant}) {
    const rect=(x,y,w,height,tone='mid',radius=3)=>h('rect',{key:[x,y,w,height,tone].join('-'),x,y,width:w,height,rx:radius,className:'cdl-preview-'+tone});
    const elements=[rect(2,2,156,86,'canvas',6),rect(10,9,140,5,'line',2)];
    const tiles=(n,start=20,height=43)=>Array.from({length:n},(_,i)=>rect(10+i*(140/n+2),start,140/n-3,height,i===0?'dark':'mid'));
    if(type==='hero'||type==='promo'){
      if(variant==='split'||variant==='editorial'){
        elements.push(rect(10,21,69,55,'mid'),rect(88,30,53,7,'dark'),rect(88,43,45,4,'line'),rect(88,51,39,4,'line'));
      }else{
        elements.push(rect(10,20,140,57,'mid'),rect(20,37,58,7,'light'),rect(20,49,44,4,'light'));
      }
    }else if(type==='categories'||type==='products'){
      if(variant==='bands'){elements.push(rect(10,20,140,16,'mid'),rect(10,40,140,16,'dark'),rect(10,60,140,16,'mid'));}
      else if(variant==='editorial'){elements.push(rect(10,20,53,56,'mid'),rect(70,27,65,7,'dark'),rect(70,41,55,5,'line'),rect(70,51,61,5,'line'));}
      else if(variant==='mosaic'){elements.push(rect(10,20,67,56,'dark'),rect(81,20,69,26,'mid'),rect(81,50,69,26,'mid'));}
      else elements.push(...tiles(variant==='grid'||type==='products'?4:3),...Array.from({length:3},(_,i)=>rect(11+i*48,69,34,4,'line',2)));
    }else if(type==='agency-cards'){
      elements.push(rect(24,28,91,46,'light'),rect(34,23,91,46,'mid'),rect(44,18,91,46,'dark'));
    }else if(type==='agency-studio'){
      elements.push(rect(14,19,80,8,'light'),rect(14,30,112,7,'mid'),rect(10,43,140,36,'dark'));
    }else if(type==='agency-scroll'){
      // Typographic welcome, not the retired 3D device.
      elements.push(rect(32,21,96,9,'dark'),rect(40,35,80,9,'dark'),rect(48,49,64,9,'mid'),rect(50,64,60,4,'line'),rect(59,75,42,6,'dark'));
    }else if(type==='agency-about'){
      elements.push(rect(13,19,123,8,'light'),rect(13,31,105,4,'mid'),rect(13,43,134,33,'dark',8),rect(20,52,33,13,'mid',4),rect(62,52,33,13,'mid',4),rect(104,52,33,13,'mid',4));
    }else if(type==='agency-bento'){
      elements.push(rect(10,19,140,31,'dark',6),rect(10,54,68,20,'mid',5),rect(82,54,68,20,'mid',5),rect(10,77,140,7,'line',3));
    }else if(type==='agency-contact-bento'){
      elements.push(rect(10,19,140,32,'dark',6),rect(10,55,68,20,'mid',5),rect(82,55,68,20,'mid',5),rect(10,78,140,7,'line',3));
    }else if(type==='agency-project'){
      elements.push(rect(14,21,131,8,'light',3),rect(14,35,65,20,'dark',5),rect(83,35,62,20,'dark',5),rect(14,60,131,8,'mid',4));
    }else if(type==='agency-detail'){
      elements.push(rect(12,20,136,31,'dark',7),rect(12,57,98,7,'light',2),rect(12,69,121,3,'mid',1),rect(12,76,76,3,'mid',1));
    }else if(type==='agency-services'){
      elements.push(...tiles(4,22,52));
    }else if(type==='agency-process'){
      elements.push(h('path',{key:'connector',d:'M31 45H129',className:'cdl-preview-stroke'}),...[25,80,135].map((x,i)=>h('circle',{key:'step'+i,cx:x,cy:45,r:12,className:i===0?'cdl-preview-dark':'cdl-preview-mid'})));
    }else if(type==='story'){
      elements.push(rect(10,21,66,55,'mid'),rect(85,29,58,7,'dark'),rect(85,42,52,4,'line'),rect(85,50,43,4,'line'));
      if(variant==='image-right'){elements.splice(1);elements.push(rect(10,29,55,7,'dark'),rect(10,42,46,4,'line'),rect(10,50,40,4,'line'),rect(72,21,78,55,'mid'));}
    }else if(type==='info'){
      elements.push(...tiles(3,22,52));
    }else if(type==='contact'){
      elements.push(rect(13,26,52,8,'dark'),rect(13,42,46,5,'line'),rect(13,54,49,5,'line'),rect(76,23,70,49,'mid'));
    }
    return h('span',{className:'cdl-section-preview','aria-hidden':true},h('svg',{viewBox:'0 0 160 90',focusable:'false',preserveAspectRatio:'xMidYMid meet'},elements));
  }
  const sectionDescriptions={hero:'Fotoğraf ağırlıklı üst vitrin',categories:'6 farklı kategori yerleşimi',products:'Yeni ürünler veya çok satanlar',promo:'4 farklı tanıtım yerleşimi',story:'Hikâye, ekip veya üretim süreci',info:'Değerler, hizmetler ve kısa bilgiler',contact:'Telefon, e-posta, adres ve saatler','agency-cards':'Üç kartlı etkileşimli ajans karşılama bölümü','agency-scroll':'Eski editoryal karşılama · kayıtlı bölümler korunur','agency-studio':'MONA referansındaki koyu karşılama ve tek odak görseli','agency-services':'Eski yatay hizmet kartları · kayıtlı bölümler korunur','agency-bento':'Büyük görsel, iki küçük kart ve destek bandı','agency-about':'Tek bölüm · kısa tanıtım, tekrarlanan ilkeler ve proje çağrısı','agency-contact-bento':'Tek proje kartı, iletişim yolları ve stüdyo bilgileri','agency-project':'İki adım · hizmet, zaman, ölçek ve güvenli teklif talebi','agency-detail':'Büyük görsel, açıklama, kapsam etiketleri ve proje bağlantısı','agency-process':'Üç aşamalı etkileşimli çalışma süreci'};
  const typeSuitability=type=>agencyTypes.includes(type)?'Ajans':['categories','products'].includes(type)?'E-ticaret':'Her iki şablon';
  const sectionNames=Object.keys(names).map(type=>'codela/section-'+type);
  const uuid=()=>globalThis.crypto?.randomUUID?.()||'section-'+Date.now().toString(36)+'-'+Math.random().toString(36).slice(2);
  const defaults=(type)=>({schemaVersion:1,id:'',enabled:true,variant:Object.keys(variants[type])[0],title:'',description:'',...(type==='agency-contact-bento'?{public_email:'',whatsapp_phone:'',contact_phone:'',map_coordinates:'',studio_name:'Codela · Dijital stüdyo',studio_hours:''}:type==='contact'?{phone:'',email:'',address:'',hours:'',directions_url:''}:type==='products'?{source:'new',category_id:0,limit:4,show_all:true}:{items:[]})});
  const fresh=type=>{
    const base={...defaults(type),id:uuid()};
    if(type==='agency-about')return {...base,
      title:'Dijitalde iyi görünmek yetmez. İyi çalışmalı.',
      description:'Codela, markalar için web siteleri, e-ticaret deneyimleri ve özel yazılımlar tasarlayan bir dijital stüdyo. Fikirden yayına, tasarım ve teknolojiyi tek bir bütün olarak ele alıyoruz.',
      approach_title:'Az karmaşa. Daha iyi deneyim.',
      approach_description:'Her projede önce asıl ihtiyacı anlamaya odaklanıyoruz. Ardından tasarım kararlarını, teknik altyapıyı ve kullanıcı deneyimini aynı hedef etrafında birleştiriyoruz.',
      contact_title:'Aklında bir proje mi var?',
      contact_description:'İhtiyacını kısaca anlat. Nereden başlayabileceğimizi birlikte netleştirelim.',
      items:[['Önce doğru çözüm','İşin amacını ve kullanıcıların ihtiyacını netleştirir, gereksiz karmaşıklığı azaltırız.'],['Tasarım ve yazılım birlikte','Görsel kaliteyi hız, erişilebilirlik ve sürdürülebilir koddan ayrı düşünmeyiz.'],['Şeffaf iş birliği','Kararları anlaşılır kılar, geri bildirimleri sürecin doğal parçası olarak ele alırız.']].map(([title,body])=>({...emptyItem(),title,body}))};
    if(type==='agency-cards')return {...base,title:'WordPress’te sınırları kaldıran dijital ajans.',description:'Kurumsal web siteleri, WooCommerce mağazaları ve özel yazılım çözümleri.',items:[['Web Tasarımı','Özgün, hızlı ve mobil öncelikli web deneyimleri.'],['E-Ticaret','WooCommerce ile size özel satış deneyimi.'],['Özel Geliştirme','İşinize özel eklentiler ve entegrasyonlar.']].map(([title,body])=>({...emptyItem(),title,body}))};
    if(type==='agency-scroll')return {...base,title:'Markanıza özel web siteleri, e-ticaret ve yazılım.',description:'İşiniz için doğru dijital deneyimi tasarlıyor, geliştiriyor ve yayına alıyoruz.',items:[]};
    if(type==='agency-studio')return {...base,title:'Markanız için dijitalin ötesinde.',description:'Web tasarım, e-ticaret ve özel yazılım çözümleri.',items:[]};
    if(type==='agency-contact-bento')return {...base,title:'Birlikte başlayalım.',description:'İhtiyacını paylaş, birlikte netleştirelim.'};
    if(type==='agency-project')return {...base,title:'Neye odaklanıyoruz?',description:'',items:[]};
    if(type==='agency-detail')return {...base,title:'Web Tasarım',description:'Markanızın duruşunu ilk saniyede hissettiren, mobil öncelikli ve dönüşüm odaklı modern web arayüzleri tasarlıyoruz.',variant:'web',items:['UI / UX Tasarım','Kurumsal Web','Landing Page','Tasarım Sistemi'].map(title=>({...emptyItem(),title,body:''}))};
    if(type==='agency-bento')return {...base,title:'Uzmanlık Alanları',description:'',items:[['Web Tasarım','Kurumsal · Arayüz · Dönüşüm'],['E-Ticaret','Satış · Akış'],['Özel Yazılım','Ölçek · API'],['Optimizasyon / Destek','Hız · Güvenlik · Sürekli bakım']].map(([title,body])=>({...emptyItem(),title,body}))};
    if(type==='agency-services')return {...base,title:'WordPress üzerine her türlü çözüm.',description:'Projenize göre şekillenen dijital hizmetler.',items:[['Kurumsal Web Tasarım','Markanıza özel, mobil öncelikli kurumsal web siteleri.'],['Elementor & Widget','Kolay yönetilebilir, markanıza özel bileşenler.'],['WooCommerce','Ödeme ve kargo entegrasyonlu e-ticaret çözümleri.'],['Özel Yazılım','WordPress eklentileri ve API bağlantıları.']].map(([title,body])=>({...emptyItem(),title,body}))};
    if(type==='agency-process')return {...base,title:'Birlikte nasıl çalışıyoruz?',description:'Keşiften yayına kadar şeffaf bir süreç.',items:[['Analiz ve Planlama','Hedefleri, site haritasını ve ihtiyaçlara uygun altyapıyı belirleriz.'],['Tasarım ve Geliştirme','Arayüz, widget ve entegrasyonları test ortamında geliştiririz.'],['Test, Yayın ve Destek','Hız, mobil, güvenlik kontrollerinden sonra yayına alırız.']].map(([title,body])=>({...emptyItem(),title,body}))};
    return {...base,...(['story','info'].includes(type)?{items:[emptyItem()]}:{})};
  };
  const emptyItem=()=>({id:uuid(),enabled:true,image_id:0,mobile_image_id:0,term_id:0,title:'',body:'',subtitle:'',button_label:'',button_url:'',focal_x:50,focal_y:50});
  const field=(label,value,onChange,maxLength=100)=>h(TextControl,{label,value:value||'',onChange,maxLength});
  const maxSections=config.maxSections||10,maxProducts=config.maxProducts||48;
  const productCount=blocks=>blocks.reduce((n,b)=>n+(b.name==='codela/section-products'&&b.attributes.data?.enabled!==false?(b.attributes.data?.limit||4):0),0);
  // Small editor-session cache shares pending requests as well as completed metadata.
  // Failed requests are evicted so reopening a field can retry; no storefront data is cached here.
  const mediaCache=new Map();
  function rememberMedia(media){
    if(!media?.id)return;
    mediaCache.delete(media.id);mediaCache.set(media.id,Promise.resolve(media));
    if(mediaCache.size>128)mediaCache.delete(mediaCache.keys().next().value);
  }
  function getMedia(id){
    if(!mediaCache.has(id)){
      const request=wp.apiFetch({path:'/wp/v2/media/'+id}).catch(error=>{if(mediaCache.get(id)===request)mediaCache.delete(id);throw error;});
      mediaCache.set(id,request);
      if(mediaCache.size>128)mediaCache.delete(mediaCache.keys().next().value);
    }
    return mediaCache.get(id);
  }
  function ImageField({id,onChange,label}) {
    const [image,setImage]=useState(null),[error,setError]=useState('');
    useEffect(()=>{let active=true;setImage(null);setError('');if(!id)return;
      getMedia(id).then(media=>{if(active)setImage(media);}).catch(()=>{if(active)setError('Görsel yüklenemedi; silinmiş veya erişilemiyor olabilir. Yeniden seçin.');});
      return()=>{active=false;};
    },[id]);
    return h('div',{className:'cdl-layout-media'},h('span',{className:'cdl-layout-label'},label),
      image&&h('img',{src:image.media_details?.sizes?.thumbnail?.source_url||image.sizes?.thumbnail?.url||image.source_url||image.url,alt:'',loading:'lazy'}),
      h(MediaUploadCheck,null,h(MediaUpload,{allowedTypes:['image'],value:id,onSelect:media=>{rememberMedia(media);onChange(media.id);},render:({open})=>h(Button,{variant:'secondary',onClick:open},id?'Görseli değiştir':'Görsel seç')})),
      !!id&&h(Button,{variant:'tertiary',onClick:()=>onChange(0)},'Kaldır'),error&&h('p',{className:'cdl-layout-warning',role:'status'},error));
  }
  function Advanced({children}){
    const [open,setOpen]=useState(false);
    return h('details',{className:'cdl-layout-advanced',onToggle:event=>setOpen(event.currentTarget.open)},h('summary',null,'Ek ayarlar'),open&&h('div',{className:'cdl-layout-fields'},children));
  }
  function CategoryField({value,onChange,label='Kategori',allowAll=true}) {
    const [query,setQuery]=useState(''),[page,setPage]=useState(1),[terms,setTerms]=useState([]),[selected,setSelected]=useState(''),[loading,setLoading]=useState(false),[error,setError]=useState('');
    useEffect(()=>{const controller=new AbortController();setLoading(true);setError('');
      const timer=setTimeout(()=>{wp.apiFetch({path:'/codela/v1/page-categories?search='+encodeURIComponent(query)+'&page='+page,signal:controller.signal}).then(data=>{setTerms(data);setLoading(false);}).catch(e=>{if(e.name!=='AbortError'){setError('Kategoriler yüklenemedi. Tekrar arayın.');setLoading(false);}});},200);
      return()=>{clearTimeout(timer);controller.abort();};
    },[query,page]);
    useEffect(()=>{let active=true;setSelected('');if(!value)return;wp.apiFetch({path:'/codela/v1/page-categories?include='+value}).then(data=>{if(active)setSelected(data[0]?.name||'Kategori bulunamadı; bu seçim sitede gösterilmeyecek. #'+value);}).catch(()=>{if(active)setSelected('Seçili kategori yüklenemedi. Yeniden seçin.');});return()=>{active=false;};},[value]);
    return h('fieldset',{className:'cdl-layout-category'},h('legend',null,label),h('p',{className:'cdl-layout-help'},value?selected:(allowAll?'Tüm kategoriler':'Kategori seçilmedi')),field('Kategori ara',query,v=>{setQuery(v);setPage(1);},80),loading?h(Spinner):h(Fragment,null,error&&h('p',{role:'alert'},error),h('div',{className:'cdl-layout-options'},allowAll&&h(Button,{variant:!value?'primary':'secondary',onClick:()=>onChange(0)},'Tümü'),terms.map(term=>h(Button,{key:term.id,variant:value===term.id?'primary':'secondary',onClick:()=>{onChange(term.id);setSelected(term.name);}},term.name+(term.parent?' · alt kategori':'')))),h('div',{className:'cdl-layout-actions'},h(Button,{disabled:page<=1,onClick:()=>setPage(page-1)},'Önceki'),h('span',null,'Sayfa '+page),h(Button,{disabled:terms.length<20,onClick:()=>setPage(page+1)},'Sonraki'))));
  }
  function ItemEditor({item,type,onChange,onMove,onRemove,index,total,autoOpen}) {
    const [open,setOpen]=useState(!!autoOpen),patch=(key,value)=>onChange({...item,[key]:value});
    const contentType=['story','info',...agencyTypes].includes(type);
    const missing=item.enabled!==false&&(contentType?!item.title&&!item.body:type==='categories'?!item.term_id:!item.image_id);
    return h('div',{className:'cdl-layout-item'},
      h('div',{className:'cdl-layout-actions'},
        h(Button,{className:'cdl-layout-item-title','aria-expanded':open,onClick:()=>setOpen(!open)},h('span',null,(index+1)+'. '+(item.title||names[type]+' öğesi')),h('small',null,(item.body||item.subtitle||'').slice(0,95)),h('span',{className:'cdl-layout-item-chevron','aria-hidden':true},open?'⌃':'›')),
        h(Button,{label:'Öğeyi yukarı taşı',disabled:index===0,onClick:()=>onMove(-1)},'↑'),
        h(Button,{label:'Öğeyi aşağı taşı',disabled:index===total-1,onClick:()=>onMove(1)},'↓'),
        h(Button,{isDestructive:true,onClick:onRemove},'Sil')),
      open&&missing&&h('p',{className:'cdl-layout-warning',role:'status'},contentType?'Metin eklenene kadar bu öğe sitede görünmez.':type==='categories'?'Kategori seçilmediği için bu öğe sitede görünmeyecek.':'Görsel seçilmediği için bu slayt sitede görünmeyecek.'),
      open&&h('div',{className:'cdl-layout-fields'},
        type==='categories'&&h(CategoryField,{label:'Bağlanacak kategori',value:item.term_id||0,onChange:v=>patch('term_id',v),allowAll:false}),
        !['info',...agencyTypes].includes(type)&&h(ImageField,{label:type==='story'?'Görsel · isteğe bağlı':type==='categories'?'Kategori görseli · boşsa kategori görseli kullanılır':'Görsel',id:item.image_id||0,onChange:v=>patch('image_id',v)}),
        field(type==='agency-detail'?'Kapsam etiketi':'Başlık',item.title,v=>patch('title',v)),
        contentType?(type==='agency-detail'?null:h(TextareaControl,{label:'Metin',value:item.body||'',maxLength:type==='story'?2000:500,onChange:v=>patch('body',v)})):h(TextareaControl,{label:'Alt metin',value:item.subtitle||'',maxLength:300,onChange:v=>patch('subtitle',v)}),
        h(Advanced,null,
          h(ToggleControl,{label:'Öğeyi göster',checked:item.enabled!==false,onChange:v=>patch('enabled',v)}),
          !['info',...agencyTypes].includes(type)&&h(ImageField,{label:'Mobil görsel · isteğe bağlı',id:item.mobile_image_id||0,onChange:v=>patch('mobile_image_id',v)}),
          !['categories','info',...agencyTypes].includes(type)&&h(Fragment,null,field('Buton metni · isteğe bağlı',item.button_label,v=>patch('button_label',v),40),field('Bağlantı · /koleksiyon/ veya https://…',item.button_url,v=>patch('button_url',v),2048)),
          !['info',...agencyTypes].includes(type)&&h(RangeControl,{label:'Görsel odağı · yatay',value:item.focal_x??50,min:0,max:100,onChange:v=>patch('focal_x',v)}),
          !['info',...agencyTypes].includes(type)&&h(RangeControl,{label:'Görsel odağı · dikey',value:item.focal_y??50,min:0,max:100,onChange:v=>patch('focal_y',v)}))));
  }
  function AddSection({rootId,index,hasHero,count,remaining,onAdded,suggestedTemplate='commerce',compact=false}) {
    const [open,setOpen]=useState(false),[chosen,setChosen]=useState(''),[template,setTemplate]=useState(suggestedTemplate),[search,setSearch]=useState('');
    const {insertBlock}=useDispatch('core/block-editor');
    const available=type=>count<maxSections&&!(type==='hero'&&hasHero)&&!(type==='products'&&remaining<4);
    const recommend=type=>typeSuitability(type)==='Her iki şablon'||typeSuitability(type)===(template==='agency'?'Ajans':'E-ticaret');
    const add=(type,variant)=>{
      if(!available(type))return;
      const data={...fresh(type),variant:variant||Object.keys(variants[type])[0]};
      insertBlock(createBlock('codela/section-'+type,{data}),type==='hero'?0:index,rootId);
      setChosen('');setOpen(false);setSearch('');onAdded(data.id);
    };
    const pick=type=>{
      if(!available(type))return;
      if(Object.keys(variants[type]).length===1)add(type);
      else setChosen(type);
    };
    const list=Object.keys(names).filter(type=>!retiredAgencyInsertTypes.includes(type)&&(names[type]+' '+sectionDescriptions[type]).toLocaleLowerCase('tr').includes(search.toLocaleLowerCase('tr')));
    const card=type=>h(Button,{key:type,className:'cdl-layout-type-card',disabled:!available(type),'aria-label':names[type]+' '+(type==='products'&&remaining<4?'Ürün sınırına ulaşıldı':sectionDescriptions[type]),onClick:()=>pick(type)},
      h(SectionPreview,{type}),h('span',{className:'cdl-layout-card-copy'},
        h('strong',null,names[type]),h('small',null,sectionDescriptions[type]),
        h('span',{className:'cdl-layout-suitability'},typeSuitability(type))));
    return h('div',{className:compact?'cdl-layout-insert':'cdl-layout-add'},
      h(Button,{variant:'secondary',disabled:count>=maxSections,onClick:()=>{setOpen(!open);setChosen('');},'aria-expanded':open,'aria-label':compact?'Buraya bölüm ekle':'Bölüm ekle'},
        count>=maxSections?'10 bölüm sınırına ulaşıldı':compact?'+':' + Bölüm ekle'),
      open&&h('div',{className:'cdl-layout-library'},
        chosen?h(Fragment,null,
          h('div',{className:'cdl-layout-library-head'},
            h(Button,{variant:'tertiary',onClick:()=>setChosen('')},'← Bölümlere dön'),
            h('strong',null,names[chosen]+' · Görünüm seç')),
          h('div',{className:'cdl-layout-type-picker is-variants'},Object.entries(variants[chosen]).map(([value,label])=>
            h(Button,{key:value,className:'cdl-layout-type-card','aria-label':'Görünüm seç: '+label,onClick:()=>add(chosen,value)},
              h(SectionPreview,{type:chosen,variant:value}),h('span',{className:'cdl-layout-card-copy'},h('strong',null,label),h('small',null,'Bu görünümle ekle')))))):
          h(Fragment,null,
            h('div',{className:'cdl-layout-library-head'},
              h('strong',null,'Bölüm seç'),
              h('span',null,'Tüm bölümler kullanılabilir')),
            h('div',{className:'cdl-layout-picker-controls'},
              h('div',{className:'cdl-layout-template-switch',role:'group','aria-label':'Öneri şablonu'},
                [['agency','Ajans'],['commerce','E-ticaret']].map(([value,label])=>
                  h(Button,{key:value,variant:'tertiary','aria-pressed':template===value,onClick:()=>setTemplate(value)},label))),
              h('input',{type:'search','aria-label':'Bölüm ara',placeholder:'Bölüm ara…',value:search,onChange:e=>setSearch(e.target.value)})),
            list.length?h(Fragment,null,
              h('div',{className:'cdl-layout-group-label'},'Önerilen bölümler'),
              h('div',{className:'cdl-layout-type-picker'},list.filter(recommend).map(card)),
              !!list.filter(type=>!recommend(type)).length&&h(Fragment,null,
                h('div',{className:'cdl-layout-group-label'},'Diğer şablon bölümleri',h('small',null,' · Bunları da kullanabilirsin')),
                h('div',{className:'cdl-layout-type-picker'},list.filter(type=>!recommend(type)).map(card)))) :
              h('p',{className:'cdl-layout-help'},'Aramanızla eşleşen bölüm bulunamadı.'))));
  }
  function LayoutEdit({clientId}) {
    const blocks=useSelect(select=>select('core/block-editor').getBlocks(clientId),[clientId]);
    const [activeId,setActiveId]=useState(null),[removed,setRemoved]=useState(null);
    const {updateBlockAttributes,insertBlock,insertBlocks}=useDispatch('core/block-editor');const {lockPostSaving,unlockPostSaving}=useDispatch('core/editor');
    const count=blocks.length,heroes=blocks.filter(b=>b.name==='codela/section-hero'),products=productCount(blocks),remaining=maxProducts-products;
    const invalid=count>maxSections?'En fazla 10 bölüm kullanabilirsiniz.':products>maxProducts?'Hız bütçesi aşıldı: en fazla 48 ürün gösterilebilir.':heroes.length>1||heroes.length&&blocks[0].name!=='codela/section-hero'?'Tek vitrin olmalı ve ilk sırada bulunmalı.':'';
    useEffect(()=>{if(config.classic){const form=document.getElementById('post');const check=event=>{if(invalid){event.preventDefault();document.getElementById('codela-page-layout').scrollIntoView({block:'center'});}};form?.addEventListener('submit',check);return()=>form?.removeEventListener('submit',check);}const key='codela-layout-'+clientId;if(invalid)lockPostSaving(key);else unlockPostSaving(key);return()=>unlockPostSaving(key);},[invalid,clientId]);
    useEffect(()=>{const ids=new Set();blocks.forEach(block=>{const data=block.attributes.data||{};if(!data.id||ids.has(data.id)){const id=uuid();updateBlockAttributes(block.clientId,{data:{...fresh(block.name.replace('codela/section-','')),...data,id}});ids.add(id);}else ids.add(data.id);});},[blocks.map(b=>b.clientId+':'+b.attributes.data?.id).join('|')]);
    const alreadyRestored=!!removed&&blocks.some(block=>block.attributes.data?.id===removed.block.attributes.data?.id);
    useEffect(()=>{if(alreadyRestored)setRemoved(null);},[alreadyRestored]);
    const restoreBlocked=!!removed&&(alreadyRestored||count>=maxSections||removed.block.name==='codela/section-hero'&&heroes.length>0||productCount([removed.block])>remaining);
    const restore=()=>{
      if(!removed||restoreBlocked)return;
      const block=removed.block;
      const position=block.name==='codela/section-hero'?0:Math.max(heroes.length?1:0,Math.min(removed.index,count));
      insertBlock(block,position,clientId);setActiveId(block.attributes.data.id);setRemoved(null);
    };
    return h('div',{className:'cdl-page-layout-editor'},
      h('div',{className:'cdl-layout-heading'},h('div',null,h('h2',null,'Bölümler'),h('p',null,count+' / 10 bölüm · '+products+' / 48 ürün · '+Math.max(0,remaining)+' ürün daha eklenebilir')),h('span',{className:'cdl-layout-scope'},'Bu sayfaya özel')),
      !config.supported&&h(Notice,{status:'warning',isDismissible:false},'Etkin tema Codela görünümlerini desteklemiyor. İçerik korunur; temel görünüm kullanılır.'),
      invalid&&h(Notice,{status:'error',isDismissible:false},invalid),
      removed&&h(Notice,{status:'info',onRemove:()=>setRemoved(null)},'Bölüm silindi. ',h(Button,{disabled:restoreBlocked,onClick:restore},'Bölümü geri al'),restoreBlocked&&h('span',null,' Geri almak için bölüm/ürün sınırında yer açın; tek vitrin kuralı korunur.')),
      !count&&h('div',{className:'cdl-layout-starters'},h('p',null,'Boş bir düzenle başlayın veya başlangıç bölümlerini ekleyin. Metin alanınız değişmez; örnek iletişim bilgisi eklenmez.'),['about','contact'].map(kind=>h(Button,{key:kind,variant:'secondary',onClick:()=>{const types=kind==='about'?['agency-about']:['contact'];const added=types.map(type=>{const data=fresh(type);if(type!=='agency-about')data.title={story:'Hikâyemiz',info:'Değerlerimiz',contact:'Bize ulaşın'}[type];if(type==='info')data.items=[emptyItem(),emptyItem(),emptyItem()];return createBlock('codela/section-'+type,{data});});insertBlocks(added,0,clientId);setActiveId(added[0].attributes.data.id);}},kind==='about'?'Hakkımızda düzeni ekle':'İletişim düzeni ekle'))),
      !count&&h('p',null,'Bölüm türünü seçin ve içeriği ekleyin. Bölümleri tutamaktan sürükleyin veya yukarı/aşağı düğmeleriyle sıralayın.'),
      blocks.map((block,i)=>h(Fragment,{key:block.clientId},
        h(SectionEdit,{clientId:block.clientId,type:block.name.replace('codela/section-',''),attributes:block.attributes,
          open:activeId===block.clientId||activeId===block.attributes.data?.id,onOpen:()=>setActiveId(activeId===block.clientId?null:block.clientId),onAdded:setActiveId,
          onRemoved:()=>{setRemoved({block,index:blocks.indexOf(block)});setActiveId(null);},
          setAttributes:attrs=>updateBlockAttributes(block.clientId,attrs)}),
        h(AddSection,{rootId:clientId,index:i+1,count,hasHero:heroes.length>0,remaining,onAdded:setActiveId,
          suggestedTemplate:blocks.some(b=>agencyTypes.includes(b.name.replace('codela/section-','')))?'agency':'commerce',compact:true}))),
      h(AddSection,{rootId:clientId,index:count,count,hasHero:heroes.length>0,remaining,onAdded:setActiveId,suggestedTemplate:blocks.some(b=>agencyTypes.includes(b.name.replace('codela/section-','')))?'agency':'commerce'}));
  }
  function SectionEdit({attributes,setAttributes,clientId,type,open,onOpen,onAdded,onRemoved}) {
    const [removed,setRemoved]=useState(null),[newItemId,setNewItemId]=useState(null),heading=useRef(),fields=useRef();
    const data={...defaults(type),...attributes.data};const patch=(key,value)=>setAttributes({data:{...data,[key]:value}});
    const info=useSelect(select=>{const editor=select('core/block-editor'),root=editor.getBlockRootClientId(clientId),siblings=editor.getBlocks(root);return{root,siblings,index:siblings.findIndex(b=>b.clientId===clientId)};},[clientId]);
    const {moveBlocksUp,moveBlocksDown,insertBlock,removeBlock,moveBlockToPosition}=useDispatch('core/block-editor');
    const index=info.index,count=info.siblings.length,hasHero=info.siblings.some(b=>b.name==='codela/section-hero');
    const remaining=maxProducts-productCount(info.siblings),ownProducts=type==='products'&&data.enabled!==false?data.limit:0;
    const move=direction=>{(direction<0?moveBlocksUp:moveBlocksDown)([clientId],info.root);requestAnimationFrame(()=>heading.current?.focus());};
    const items=data.items||[],itemLimit=type==='categories'?12:type==='story'?1:['agency-services','agency-bento','agency-detail'].includes(type)?4:agencyTypes.includes(type)?3:8,updateItems=next=>patch('items',next);
    const itemAlreadyRestored=!!removed&&items.some(item=>item.id===removed.item.id);
    useEffect(()=>{if(itemAlreadyRestored)setRemoved(null);},[itemAlreadyRestored]);
    useEffect(()=>{if(!open)return;const frame=requestAnimationFrame(()=>fields.current?.querySelector('button:not(:disabled),input,select')?.focus());return()=>cancelAnimationFrame(frame);},[open]);
    const moveItem=(i,d)=>{const next=[...items];[next[i],next[i+d]]=[next[i+d],next[i]];updateItems(next);};
    const addItems=media=>{
      const selected=(Array.isArray(media)?media:[media]).filter(image=>image?.id);
      if(!selected.length)return;
      // The media frame cannot limit multi-selection; never silently discard a selection.
      if(selected.length>itemLimit-items.length){setMediaError('Bu bölümde '+(itemLimit-items.length)+' görsel için yer var. Daha az görsel seçin.');return;}
      setMediaError('');selected.forEach(rememberMedia);
      const added=selected.map(image=>({...emptyItem(),image_id:image.id}));
      setNewItemId(added[0].id);updateItems([...items,...added]);
    };
    const [mediaError,setMediaError]=useState('');
    const duplicateBlocked=type==='hero'||count>=maxSections||ownProducts>remaining;
    const duplicate=()=>{if(duplicateBlocked)return;const next={...data,id:uuid(),...(!['products','contact'].includes(type)?{items:items.map(item=>({...item,id:uuid()}))}:{})};insertBlock(createBlock('codela/section-'+type,{data:next}),index+1,info.root);onAdded(next.id);};
    const contentType=['story','info',...agencyTypes].includes(type);
    const missing=items.filter(item=>item.enabled!==false&&(contentType?!item.title&&!item.body:type==='categories'?!item.term_id:!item.image_id)).length;
    const emptyContact=type==='contact'&&!['phone','email','address','hours','directions_url'].some(key=>data[key]);
    const summary=type==='agency-project'?'4 hizmet · hedef zaman · proje ölçeği · gerçek gönderim':type==='agency-contact-bento'?'Proje kartı · e-posta · hızlı hat · stüdyo':type==='agency-detail'?'Hizmet açıklaması · '+items.length+' kapsam etiketi · başvuru bağlantısı':type==='agency-studio'?'Başlık · tek görsel · hizmetler bağlantısı':type==='agency-scroll'?'Editoryal başlık · iletişim bağlantısı':type==='contact'?['phone','email','address','hours'].filter(key=>data[key]).length+' bilgi alanı':type==='products'?data.limit+' ürün · '+(data.source==='best_sellers'?'Çok satanlar':'Yeni ürünler'):items.length+' '+(type==='categories'?'kategori':contentType?'içerik':'görsel');
    const props={className:'cdl-section-editor'+(data.enabled===false?' is-disabled':''),'data-section-id':clientId,
      onDragOver:event=>{if(type!=='hero')event.preventDefault();},
      onDrop:event=>{event.preventDefault();const source=event.dataTransfer.getData('application/x-codela-section');const sibling=info.siblings.find(b=>b.clientId===source);if(type==='hero'||!sibling||sibling.name==='codela/section-hero'||source===clientId)return;moveBlockToPosition(source,info.root,info.root,index);}
    };
    return h('div',props,
      h('div',{className:'cdl-section-summary'},
        h(Button,{className:'cdl-layout-drag',label:'Bölümü sürükle',draggable:type!=='hero',disabled:type==='hero',onDragStart:event=>{event.dataTransfer.setData('application/x-codela-section',clientId);event.dataTransfer.effectAllowed='move';}},'⋮⋮'),
        h('span',{className:'cdl-layout-type-icon','data-type':type,'aria-hidden':true}),
        h(Button,{ref:heading,onClick:onOpen,'aria-expanded':open,className:'cdl-section-title'},h('strong',null,data.title||names[type]),h('small',null,names[type]+' · '+summary+' · '+(variants[type][data.variant]||'Desteklenmeyen görünüm')+(data.enabled===false?' · Gizli':'')),h('span',{className:'cdl-layout-expand','aria-hidden':true},open?'▴':'›')),
        open&&h('div',{className:'cdl-layout-actions cdl-layout-section-actions'},
          h(Button,{label:'Bölümü yukarı taşı',disabled:type==='hero'||index<=(hasHero?1:0),onClick:()=>move(-1)},'↑'),
          h(Button,{label:'Bölümü aşağı taşı',disabled:type==='hero'||index===count-1,onClick:()=>move(1)},'↓'),
          h(Button,{label:data.enabled===false?'Bölümü göster':'Bölümü gizle',disabled:data.enabled===false&&type==='products'&&data.limit>remaining,onClick:()=>patch('enabled',data.enabled===false)},data.enabled===false?'Göster':'Gizle'),
          h(Button,{disabled:duplicateBlocked,onClick:duplicate},'Çoğalt'),
          h(Button,{isDestructive:true,onClick:()=>{onRemoved();removeBlock(clientId);}},'Sil'))),
      data.enabled!==false&&type==='agency-detail'&&(!data.title||!data.description)&&h('p',{className:'cdl-layout-warning',role:'status'},'Hizmet adını ve kısa açıklamayı doldurun; boşsa detay sayfası görüntülenmez.'),
      data.enabled!==false&&!['agency-scroll','agency-studio','agency-detail','agency-contact-bento','agency-project','agency-about'].includes(type)&&(missing>0||emptyContact||!['products','contact'].includes(type)&&!items.length)&&h('p',{className:'cdl-layout-warning',role:'status'},emptyContact||!items.length?'İçerik eklenene kadar bu bölüm sitede görünmez.':missing+' öğenin içeriği eksik; bu öğeler sitede görünmez.'),
      open&&h('div',{className:'cdl-layout-fields',ref:fields},
        type==='contact'?h(Fragment,null,
          field('Telefon',data.phone,v=>patch('phone',v),40),
          field('E-posta',data.email,v=>patch('email',v),254),
          h(TextareaControl,{label:'Adres',value:data.address||'',maxLength:500,onChange:v=>patch('address',v)}),
          h(TextareaControl,{label:'Çalışma saatleri',value:data.hours||'',maxLength:300,onChange:v=>patch('hours',v)}),
          field('Yol tarifi bağlantısı · isteğe bağlı',data.directions_url,v=>patch('directions_url',v),2048),
          h('p',{className:'cdl-layout-help'},'Boş alanlar gösterilmez. Telefon ve e-posta tıklanabilir; harita kendiliğinden yüklenmez. İletişim formunuz varsa WordPress içerik alanından ekleyebilirsiniz.')):
        type==='products'?h(Fragment,null,
          field('Bölüm başlığı',data.title,v=>patch('title',v)),
          h(SelectControl,{label:'Ürün seçimi',value:data.source,options:[{value:'new',label:'Yeni ürünler'},{value:'best_sellers',label:'Çok satanlar'}],onChange:v=>patch('source',v)}),
          h(CategoryField,{value:data.category_id,onChange:v=>patch('category_id',v)}),
          h(SelectControl,{label:'Ürün adedi',value:String(data.limit),options:[4,8,12].map(n=>({value:String(n),label:String(n),disabled:data.enabled!==false&&n>remaining+ownProducts})),onChange:v=>patch('limit',Number(v))}),
          h('p',{className:'cdl-layout-help'},'Sayfada kalan ürün kapasitesi: '+Math.max(0,remaining)+'. Fiyat ve stok WooCommerce üzerinden güncel gelir.')):
        type==='agency-project'?h(Fragment,null,
          field('Proje başlığı',data.title,v=>patch('title',v)),
          h(TextareaControl,{label:'Kısa açıklama · isteğe bağlı',value:data.description||'',maxLength:300,onChange:v=>patch('description',v)}),
          h('p',{className:'cdl-layout-help'},'İki adımlı referans akışındaki 4 hizmet, 3 zaman ve 3 ölçek seçeneği korunur. E-posta veya telefonla başvuru yapılabilir. Başarı mesajı yalnız gerçek WordPress gönderimi kabul ettiğinde görünür.')):
        type==='agency-about'?h(Fragment,null,
          field('Karşılama başlığı',data.title,v=>patch('title',v),100),
          h(TextareaControl,{label:'Kısa tanıtım',value:data.description||'',maxLength:300,onChange:v=>patch('description',v)}),
          field('Yaklaşım başlığı',data.approach_title||'',v=>patch('approach_title',v),100),
          h(TextareaControl,{label:'Yaklaşım açıklaması',value:data.approach_description||'',maxLength:300,onChange:v=>patch('approach_description',v)}),
          h('p',{className:'cdl-layout-help'},'Aşağıdaki ilkeler aynı cam yüzey içinde tekrar eden tek kart bileşenidir. En fazla 3 ilke ekleyin.'),
          items.map((item,i)=>h(ItemEditor,{key:item.id,item,type,index:i,total:items.length,autoOpen:item.id===newItemId,
            onChange:next=>updateItems(items.map((v,j)=>j===i?next:v)),onMove:d=>moveItem(i,d),
            onRemove:()=>{setRemoved({item,index:i});updateItems(items.filter((_,j)=>j!==i));}})),
          h(Button,{variant:'secondary',disabled:items.length>=itemLimit,onClick:()=>{const item=emptyItem();setNewItemId(item.id);updateItems([...items,item]);}},'+ İlke ekle'),
          removed&&h(Notice,{status:'info',onRemove:()=>setRemoved(null)},'İlke silindi. ',h(Button,{disabled:items.length>=itemLimit,onClick:()=>{const next=[...items];next.splice(Math.min(removed.index,next.length),0,removed.item);updateItems(next);setRemoved(null);}},'Geri al')),
          field('Kapanış başlığı',data.contact_title||'',v=>patch('contact_title',v),100),
          h(TextareaControl,{label:'Kapanış açıklaması',value:data.contact_description||'',maxLength:300,onChange:v=>patch('contact_description',v)}),
          h('p',{className:'cdl-layout-help'},'Proje Başlat ve İletişim bağlantıları otomatik olarak sitedeki gerçek sayfalara yönlendirilir. Yeni üst menü, arka plan çizgisi veya ikinci sayfa başlığı üretilmez.')):
        type==='agency-contact-bento'?h(Fragment,null,
          field('İletişim başlığı',data.title,v=>patch('title',v)),
          h(TextareaControl,{label:'Kısa açıklama',value:data.description||'',maxLength:300,
            onChange:v=>patch('description',v)}),
          field('Telefon (+ülke kodu) · isteğe bağlı',data.contact_phone||'',v=>patch('contact_phone',v),30),
          field('Harita konumu (enlem, boylam) · isteğe bağlı',data.map_coordinates||'',v=>patch('map_coordinates',v),80),
          field('Herkese açık e-posta · isteğe bağlı',data.public_email||'',v=>patch('public_email',v),254),
          field('WhatsApp numarası · isteğe bağlı',data.whatsapp_phone||'',v=>patch('whatsapp_phone',v),30),
          field('Stüdyo adı',data.studio_name||'',v=>patch('studio_name',v),100),
          field('Bilgi bandı / çalışma saatleri · isteğe bağlı',data.studio_hours||'',v=>patch('studio_hours',v),120),
          h('p',{className:'cdl-layout-help'},
            'Boş iletişim alanları Codela genel işletme bilgilerini kullanır. Burada girilen değerler yalnızca bu bölüme uygulanır. Proje Başlat mevcut gerçek iletişim formuna gider; form güvenlik kuralları korunur.')):
        type==='agency-detail'?h(Fragment,null,
          field('Hizmet adı',data.title,v=>patch('title',v)),
          h(TextareaControl,{label:'Kısa açıklama',value:data.description||'',maxLength:300,onChange:v=>patch('description',v)}),
          h(SelectControl,{label:'Hizmet türü ve görseli',value:data.variant,
            options:Object.entries(variants[type]).map(([value,label])=>({value,label})),
            onChange:v=>patch('variant',v)}),
          h('p',{className:'cdl-layout-help'},'Kapsam etiketleri en fazla dört adettir. Referans görselleri temanın kendi dosyalarından yüklenir. Proje Başlat mevcut iletişim formuna seçilen hizmeti taşır.'),
          items.map((item,i)=>h(ItemEditor,{key:item.id,item,type,index:i,total:items.length,
            autoOpen:item.id===newItemId,
            onChange:next=>updateItems(items.map((v,j)=>j===i?next:v)),
            onMove:d=>moveItem(i,d),
            onRemove:()=>{setRemoved({item,index:i});updateItems(items.filter((_,j)=>j!==i));}})),
          h(Button,{variant:'secondary',disabled:items.length>=itemLimit,onClick:()=>{const item=emptyItem();setNewItemId(item.id);updateItems([...items,item]);}},'+ Kapsam etiketi'),
          removed&&h(Notice,{status:'info',onRemove:()=>setRemoved(null)},'Etiket silindi. ',
             h(Button,{disabled:items.length>=itemLimit,onClick:()=>{const next=[...items];next.splice(Math.min(removed.index,next.length),0,removed.item);updateItems(next);setRemoved(null);}},'Geri al'))):
        ['agency-scroll','agency-studio'].includes(type)?h(Fragment,null,
          field('Karşılama başlığı',data.title,v=>patch('title',v)),
          h(TextareaControl,{label:'Kısa açıklama',value:data.description||'',maxLength:300,onChange:v=>patch('description',v)}),
          h('p',{className:'cdl-layout-help'},type==='agency-studio'?'Orijinal MONA görseli tema varlığıdır. Başlık ve açıklama düzenlenebilir.':'Eski kayıtlı alan korunur; yeni alan için Studio Karşılama kullanın.')):
        h(Fragment,null,
          h('p',{className:'cdl-layout-help'},contentType?(type==='story'?'Metni yazın; görsel ve bağlantı isteğe bağlıdır.':agencyTypes.includes(type)?'En fazla '+itemLimit+' içerik ekleyebilirsiniz. Boş alanlar sitede görünmez.':'En fazla 8 kart ekleyebilirsiniz. Boş kartlar sitede görünmez.'):type==='categories'?'Önce kategoriyi seçin. Başlık ve görsel boşsa kategoriden alınır.':items.length+' / '+itemLimit+' görsel. Birden fazla görsel seçebilirsiniz; sıralamayı aşağıdan değiştirebilirsiniz.'),
          mediaError&&h(Notice,{status:'warning',onRemove:()=>setMediaError('')},mediaError),
          items.map((item,i)=>h(ItemEditor,{key:item.id,item,type,index:i,total:items.length,autoOpen:item.id===newItemId,
            onChange:next=>updateItems(items.map((v,j)=>j===i?next:v)),onMove:d=>moveItem(i,d),onRemove:()=>{setRemoved({item,index:i});updateItems(items.filter((_,j)=>j!==i));}})),
          contentType?h(Button,{variant:'secondary',disabled:items.length>=itemLimit,onClick:()=>{const item=emptyItem();setNewItemId(item.id);updateItems([...items,item]);}},type==='info'?'+ Kart ekle':'+ İçerik ekle'):
          type==='categories'?h(Button,{variant:'secondary',disabled:items.length>=itemLimit,onClick:()=>{const item=emptyItem();setNewItemId(item.id);updateItems([...items,item]);}},'+ Kategori ekle'):
          h(MediaUploadCheck,null,h(MediaUpload,{allowedTypes:['image'],multiple:true,gallery:false,value:[],onSelect:addItems,render:({open})=>h(Button,{variant:'secondary',disabled:items.length>=itemLimit,onClick:open},items.length?'+ Görseller ekle':'Görselleri seç')})),
          removed&&h(Notice,{status:'info',onRemove:()=>setRemoved(null)},'Öğe silindi. ',h(Button,{disabled:items.length>=itemLimit,onClick:()=>{const next=[...items];next.splice(Math.min(removed.index,next.length),0,removed.item);updateItems(next);setRemoved(null);}},'Öğeyi geri al'))),
        Object.keys(variants[type]).length>1&&h(SelectControl,{label:'Görünüm',value:data.variant,options:Object.entries(variants[type]).map(([value,label])=>({value,label})),onChange:v=>patch('variant',v)}),
        type!=='products'&&type!=='hero'&&!['agency-scroll','agency-studio','agency-about'].includes(type)&&field('Bölüm başlığı',data.title,v=>patch('title',v)),
        !['agency-scroll','agency-studio','agency-about'].includes(type)&&h(Advanced,null,
          type!=='hero'&&h(TextareaControl,{label:'Bölüm açıklaması · isteğe bağlı',value:data.description,maxLength:300,onChange:v=>patch('description',v)}),
          type==='products'&&h(ToggleControl,{label:'Tümünü gör bağlantısı',checked:data.show_all,onChange:v=>patch('show_all',v)}))));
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

