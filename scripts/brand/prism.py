# Blender 5.3.1 Cycles. Run blender --background --factory-startup --python prism.py (append -- heart for the support page artwork)
import bpy, sys, os, math
from math import *
from mathutils import Vector
from pathlib import Path
out=Path(__file__).parent
args=sys.argv[sys.argv.index('--')+1:] if '--' in sys.argv else []
if args==['heart']: args='love 960 60 pigment=0 tr=.895 metal=.113 rough=.075 coat=.45 ev=.385 tilt=10 turn=20 elev=3.4 crown=.465 yr=.41 zr=.213 curve=.05 h=.168 R=.461 peak=.94 bg=.49 zoom=5.20 D=.898 w=.555 arch=.094 crop=1'.split()
if not args: args='mark 1280 96 tr=.9 metal=.113 rough=.075 coat=.45 ev=.385 tilt=-6.1 turn=9 elev=2.93 crown=.465 yr=.41 zr=.213 curve=.05 h=.168 R=.461 peak=.94 bg=.49 zoom=5.20 D=.898 w=.555 arch=.094 crop=1'.split()
label=args[0]; width=int(args[1]); quality=int(args[2])
def opt(n,d):
    for a in args[3:]:
        if a.startswith(n+'='):return float(a.split('=')[1])
    return d
bpy.ops.wm.read_factory_settings(use_empty=True)
sc=bpy.context.scene
sc.render.engine='CYCLES'
if opt("gpu",1):
    p=bpy.context.preferences.addons['cycles'].preferences
    p.compute_device_type='HIP'
    p.refresh_devices()
    for dev in p.devices:dev.use=(dev.type=='HIP')
    sc.cycles.device='GPU' if any(d.use for d in p.devices) else 'CPU'
sc.cycles.samples=quality
sc.cycles.use_denoising=True
sc.cycles.max_bounces=12
sc.cycles.transmission_bounces=10
sc.cycles.glossy_bounces=7
sc.cycles.diffuse_bounces=3
sc.cycles.sample_clamp_indirect=14
sc.cycles.use_adaptive_sampling=True
sc.cycles.adaptive_threshold=0.01
sc.render.resolution_x=width
sc.render.resolution_y=round(width*.785)
sc.render.resolution_percentage=100
sc.render.film_transparent=True
sc.render.image_settings.file_format='PNG'
sc.render.image_settings.color_mode='RGBA'
sc.view_settings.view_transform='Standard'
sc.view_settings.exposure=opt("ev",-.35)
W=bpy.data.worlds.new("Cyclorama");sc.world=W
W.use_nodes=True; bg=W.node_tree.nodes.get('Background')
bg.inputs[0].default_value=(.82,.82,1.,1.)
bg.inputs[1].default_value=opt('bg',.50)
def put(node, key, val):node.inputs[key].default_value=val
def paint(name):
    m=bpy.data.materials.new(name);m.use_nodes=True
    return m, m.node_tree.nodes, m.node_tree.links
def panel(at, dims, color, strength, roll=0):
    v=Vector(at)
    bpy.ops.mesh.primitive_plane_add(size=2,location=at)
    o=bpy.context.object
    o.rotation_euler=(-v).to_track_quat('Z','Y').to_euler()
    o.rotation_euler.rotate_axis('Z',radians(roll))
    o.scale=(dims[0]/2,dims[1]/2,1)
    o.visible_camera=False
    o.visible_shadow=False
    m,ns,ls=paint('soft box')
    e=ns.new('ShaderNodeEmission')
    put(e,0,(*color,1.));put(e,1,strength)
    ls.new(e.outputs[0],ns.get('Material Output').inputs[0])
    o.data.materials.append(m)
panel((-3,-3.3,4),(7,1.45),(1,.89,1),6,20)
panel((-4,-1.7,.3),(.8,5),(.16,.76,1),5.2,15)
panel((3,-2.5,2.4),(1.15,6),(.85,.89,1),5.,-24)
panel((.7,-3.8,-1.7),(7,.5),(.45,.44,1),2,-26)
panel((4,1,-1.4),(3.8,4),(.5,.2,1),2.6,-40)
panel((-1,2.5,4),(7,3),(.72,.60,1),2.0,12)
panel((-1,3,-2.4),(5,.33),(.16,.53,1),4,40)
panel((-.24,-3.25,4.2),(7,.34),(.65,.94,1),7,27)
panel((-3.,-4.9,1.3),(.25,5.25),(.44,.9,1),4,36.)
panel((1,2.9,0),(2.5,4),(.40,.16,1.),.55,30)
panel((1.85,1.3,1.5),(1.2,2),(.3,.57,1.),3.,-22)
panel((-3.25,2.,1.4),(2.,3.),(.15,.83,1.),4.,-16)
panel((-.28,1.7,1.45),(3.,1.15),(.64,.53,1.),2.3,-42)
panel((.7,1.7,-1.7),(1.,1.),(.6,.81,1.),4.,40)
panel((-1.15,1.4,-1.4),(2.5,.4),(.11,.76,1.),5.,65)
panel((1,1.2,-1.65),(2.4,.33),(.37,.33,1.),5.,-20)
panel((2.26,1.,-.7),(1.5,3.),(.21,.56,1.),4.,-12)
panel((0,-.8,-4),(7,1),(.89,.73,1),3,10)
panel((-.45,-4,.15),(.20,5),(.4,.8,1),1.4,-12)

m,ns,ls=paint('Interference | Sapphire')
p=ns.get('Principled BSDF')
put(p,'Roughness',opt("rough",.125));put(p,'Metallic',opt("metal",.23))
put(p,'Transmission Weight',opt("tr",.47));put(p,'IOR',1.52)
put(p,'Coat Weight',opt('coat',.29));put(p,'Coat Roughness',.082)
put(p,'Specular IOR Level',.52)
tex=ns.new('ShaderNodeTexCoord')
sep=ns.new('ShaderNodeSeparateXYZ')
ls.new(tex.outputs['Generated'],sep.inputs[0])
ramp=ns.new('ShaderNodeValToRGB')
cr=ramp.color_ramp;cr.interpolation='B_SPLINE'
cr.elements.remove(cr.elements[1])
stops=[(0,(.01,.56,1)),(.14,(.05,.035,.92)),(.25,(.037,.003,.48)),(.36,(.075,.008,.94)),(.48,(.43,.11,1)),(.59,(.24,.007,.83)),(.7,(.018,.002,.52)),(.83,(.025,.07,.98)),(.96,(.14,.11,.97)),(1,(.14,.41,1))]
if opt('pigment',1):
    stops=[(0,(.01,.36,1)),(.055,(.025,.18,1)),(.14,(.035,.007,.58)),(.20,(.04,.001,.32)),(.25,(.1,.008,.68)),(.285,(.14,.025,.97)),(.34,(.19,.035,.97)),(.46,(.336,.076,1)),(.5,(.53,.17,1)),(.56,(.13,.009,.63)),(.68,(.018,.001,.29)),(.73,(.049,.004,.52)),(.76,(.14,.005,.9)),(.81,(.16,.026,.98)),(.91,(.068,.095,.99)),(.965,(.11,.18,1)),(1,(.22,.3,1))]
if label=='love':
    stops=[(0,(.3,.46,1)),(.14,(.05,.035,.92)),(.25,(.037,.003,.48)),(.36,(.075,.008,.94)),(.48,(.98,.11,.73)),(.59,(.65,.007,.81)),(.7,(.39,.012,.72)),(.83,(.025,.07,.98)),(.96,(.14,.11,.97)),(1,(.14,.41,1))]
for i,(t,col) in enumerate(stops):
    it=cr.elements.new(t) if i else cr.elements[0]; it.position=t;it.color=(*col,1.)
if opt('pigment',1):
    attr=ns.new('ShaderNodeAttribute')
    attr.attribute_name='tint'
    ls.new(attr.outputs['Fac'], ramp.inputs[0])
else:
    ls.new(sep.outputs['X'],ramp.inputs[0])
ls.new(ramp.outputs[0],p.inputs['Base Color'])
if label=='love':
    # Curved, glass heart made by lofting a superellipse through a cubic path.
    path = [
        ((0,-1.7), (.22,-1.7), (2,-.25), (2,.68)),
        ((2,.68), (2,1.66), (.86,2.1), (.17,1.27)),
        ((.17,1.27), (.052,1.13), (-.052,1.13), (-.17,1.27)),
        ((-.17,1.27), (-.86,2.1), (-2,1.66), (-2,.68)),
        ((-2,.68), (-2,-.25), (-.22,-1.7), (0,-1.7))
    ]
    def ctr(idx,f):
        a,b,c,d=[Vector((x,0,z)) for x,z in path[idx]]
        q=1-f
        v=a*q**3+3*q*q*f*b+3*f*f*q*c+d*f**3
        return Vector((v.x,0.24*sin(1.7*v.x+v.z*1.3),v.z))
    def curve(idx,f):
        v=ctr(idx,f)
        normal=(ctr(idx,f+.0001)-ctr(idx,f-.0001)).normalized()
        across=normal.cross(Vector((0,1,0))).normalized()
        front=across.cross(normal).normalized()
        turn=.48*sin(1.35*v.x) + .13*v.z
        n=across*cos(turn)+front*sin(turn); g=front*cos(turn)-across*sin(turn)
        for k in range(64):
            angle=2*pi*k/64
            def rounder(p): return copysign(abs(p)**.65,p)
            yield v+n*rounder(cos(angle))*(.36-.16*max(.0,1-abs(v.x)*1.6)**2)+g*rounder(sin(angle))*.345
    verts=[]
    for idx in range(len(path)):
        for i in range(88):
            verts.extend(curve(idx,i/88))
    faces=[]
    for n in range(len(verts)):
        m1=(n//64)*64 + (n+1)%64
        faces.append((n,m1,(m1+64)%len(verts),(n+64)%len(verts)))
    mesh=bpy.data.meshes.new("Heart")
    mesh.from_pydata(verts,[],faces)
    mesh.update()
    obj=bpy.data.objects.new("Love",mesh)
    sc.collection.objects.link(obj)
    import bmesh
    bm=bmesh.new()
    bm.from_mesh(mesh)
    bmesh.ops.recalc_face_normals(bm,faces=list(bm.faces))
    bm.to_mesh(mesh)
    bm.free()
else:
    R=opt('R',.333); w=opt('w',.524);h=opt('h',.16)
    H=opt('H',1.235); peak=opt('peak',.85)
    D=opt('D',.94)
    def raw(t):
        x=D*(t-2)-opt('curve',.05)*sin(t*pi*2.)
        k=round(t); u=t-k; sgn=1 if k%2 else -1
        tip=H if k%2 else peak
        mm=(H+peak-2*R)+pi*R
        a=pi*.5*R/mm
        if k==0 or k==4:
            z=peak-R+mm*(a-abs(u))+(H-peak)*max(0.,1-abs(u)*2)**2
            y=R if k==0 else -R
        else:
            v=min(1.,abs(u)/a)*pi*.5
            z=-sgn*(tip-R*(1-cos(v))-mm*max(0.,abs(u)-a))
            y=-sgn*R*sin(v)*(1. if u>0 else -1.)
        y+=opt("bulge",.065)*sin(pi*t+.5)
        return Vector((x,y,z))
    import functools
    @functools.lru_cache(None)
    def pos(t):
        if 0.26<t<3.74:
            return sum((raw(t+.01*k)*exp(-k*k/13.) for k in range(-9,10)),Vector())/sum(exp(-k*k/13.) for k in range(-9,10))
        return raw(t)
    def basis(t):
        T=(pos(t+.0001)-pos(t-.0001)).normalized()
        if t<.0002:T=(pos(t+.001)-pos(t)).normalized()
        if t>3.9998:T=(pos(t)-pos(t-.001)).normalized()
        B=Vector((1.,opt('yr',.16)*cos(pi*t+.25),opt('zr',.12)*cos(pi*t*.5-.4))).normalized()
        N=T.cross(B).normalized()
        return B,N,T
    endbev=opt('end',.098)
    def profile(t,q):
        b=opt("bev",.124)
        B,N,T=basis(t)
        rr=0.
        half=w-.115+sqrt(max(.0,.115**2-rr**2))
        inset=endbev*(1-cos(q))
        b=max(.009,b-inset)
        half-=inset; hh=h-inset
        shift=endbev*sin(q)*(1. if t>=2. else -1.)
        res=[]
        for j in range(4):
            sx=(1,-1,-1,1)[j];sy=(1,1,-1,-1)[j]
            for k in range(11):
                a=pi*.5*(j+k/10.)
                res.append((sx*(half-b)+b*cos(a),sy*(hh-b)+b*sin(a)))
            for k in range(1,13):
                f=1-k/6.5
                res.append((sx*(half-b)*f,sy*hh) if j%2==0 else (sx*half,sy*(hh-b)*f))
        for u,v in res:
            vv=v*(1+opt('crown',.16)*(1.-(u/w)**2))
            vv+=opt('arch',.061)*(u/w)**2*max(0.,cos(pi*t)**6)*min(1.,t,4.-t)
            yield pos(t)+B*u+N*vv+T*shift + Vector((0,0,-.18*(u/w)**6*max(0.,1-min(t,4.-t)*6)**2))
    rows=[(0.,k*pi/20) for k in range(10,0,-1)]+[(k/125.,0.) for k in range(501)]+[(4.,k*pi/20) for k in range(1,11)]
    verts=[];faces=[]
    for i,(t,q) in enumerate(rows):
        section=list(profile(t,q)); M=len(section)
        verts.extend(section)
        if i:
            for j in range(M):
                a=(i-1)*M+j; b=(i-1)*M+(j+1)%M
                faces.append((a,b,b+M,a+M))
    faces.extend((tuple(reversed(range(M))),tuple(range(len(verts)-M,len(verts)))))
    mesh=bpy.data.meshes.new('W • cast')
    mesh.from_pydata(verts,[],faces);mesh.update()
    tint=mesh.attributes.new('tint','FLOAT','POINT'); tint.data.foreach_set('value',[t/4 for t,q in rows for _ in range(M)])
    obj=bpy.data.objects.new('interweave',mesh);sc.collection.objects.link(obj)
obj.data.materials.append(m)
for poly in mesh.polygons:poly.use_smooth=True
obj.rotation_euler.y=radians(opt('tilt',-5))
obj.rotation_euler.z=radians(opt('turn',-6))
bpy.ops.object.camera_add(location=(0,-12.,opt('elev',1.99)))
cam=bpy.context.object;sc.camera=cam
cam.rotation_euler=(Vector((0,0,opt('cz',.08)))-cam.location).to_track_quat('-Z','Y').to_euler()
cam.data.type='ORTHO';cam.data.ortho_scale=opt('zoom',5.17)
if opt('crop',0):
    bpy.context.view_layer.update()
    world_to_cam=cam.matrix_world.inverted() @ obj.matrix_world
    V=[world_to_cam@v.co for v in obj.data.vertices]
    xmin=min(v.x for v in V);xmax=max(v.x for v in V)
    ymin=min(v.y for v in V);ymax=max(v.y for v in V)
    cam.location+=cam.rotation_euler.to_matrix() @ Vector(((xmax+xmin)/2.,(ymax+ymin)/2.,0.))
    margin=.009*(xmax-xmin)
    cam.data.ortho_scale=xmax-xmin+margin*2
    sc.render.resolution_y=ceil((ymax-ymin+margin*2)*width/cam.data.ortho_scale)
sc.render.filepath=str(out/(label+'.png'))
bpy.ops.render.render(write_still=True)
