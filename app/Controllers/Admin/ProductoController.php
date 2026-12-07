<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\CategoriaModel;
use App\Models\MarcaModel;
use App\Models\ProductoModel;
use App\Services\ProductoConfiguracionService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\Files\UploadedFile;

class ProductoController extends BaseController
{
    private const TIPOS = ['PRODUCTO', 'SERVICIO', 'COMBO'];
    private const MAX_IMAGENES_ADICIONALES = 6;
    private const MAX_ESPECIFICACIONES = 20;
    private const MAX_TAMANO_IMAGEN = 2097152;
    private const TIPOS_IMAGEN = ['image/jpeg', 'image/png', 'image/webp'];

    private const CAMPOS_FORM = [
        'serieinicial',
        'idproducto',
        'tipo',
        'idcategoria',
        'idmarca',
        'nombre',
        'descripcion',
        'modelo',
        'codigobarras',
        'idunidad',
        'precioventa',
        'garantiameses',
        'controlastock',
        'controlaserie',
        'estado',
        'componentes_combo',
        'especificaciones_presentes',
        'especificacion_nombre',
        'especificacion_valor',
        'imagenes_a_eliminar',
    ];

    protected $productoModel;
    protected $categoriaModel;
    protected $marcaModel;

    public function __construct()
    {
        $this->productoModel  = model(ProductoModel::class);
        $this->categoriaModel = model(CategoriaModel::class);
        $this->marcaModel     = model(MarcaModel::class);
    }

    public function index(): string
    {
        $todasCategorias = $this->categoriaModel->obtenerCategoriasConPadre();
        $listado = $this->productoModel->paginarConRelaciones(null, [], null, null, 1, 10);

        $data = [
            'titulo'           => 'Productos',
            'productos'        => $this->agregarDatosEdicion($this->agregarSeriesIniciales($listado['productos'])),
            'paginacion'       => $listado,
            'categoriasFiltro' => $todasCategorias,
            'categorias'       => array_values(array_filter($todasCategorias, static fn($c) => (int) $c['estado'] === 1)),
            'marcas'           => array_values(array_filter(
                $this->marcaModel->orderBy('marca', 'ASC')->findAll(),
                static fn($m) => (int) ($m['estado'] ?? 1) === 1
            )),
            'unidades'         => $this->obtenerUnidades(),
            'componentesDisponibles' => $this->productoModel->whereIn('tipo', ['PRODUCTO', 'SERVICIO'])->where('estado', 1)->orderBy('nombre', 'ASC')->findAll(),
            'componentesPorCombo' => $this->obtenerComponentesCombos(),
        ];

        return view('productos/index', $data);
    }

    public function buscar_tabla()
    {
        if (!$this->request->isAJAX()) {
            return redirect()->to(base_url('admin/productos'));
        }

        $q         = trim((string) $this->request->getGet('q'));
        $idCat     = (int) $this->request->getGet('categoria');
        $tipo      = strtoupper((string) $this->request->getGet('tipo'));
        $estadoGet = $this->request->getGet('estado');

        $tipo   = in_array($tipo, self::TIPOS, true) ? $tipo : null;
        $estado = in_array($estadoGet, ['0', '1'], true) ? (int) $estadoGet : null;

        $ids = [];
        if ($idCat) {
            $ids   = array_column($this->categoriaModel->select('idcategoria')->where('idcategoriapadre', $idCat)->findAll(), 'idcategoria');
            $ids[] = $idCat;
        }

        $pagina = max(1, (int) $this->request->getGet('pagina'));
        $porPagina = (int) $this->request->getGet('por_pagina');
        $porPagina = in_array($porPagina, [10, 20, 50], true) ? $porPagina : 10;
        $listado = $this->productoModel->paginarConRelaciones($q, $ids, $tipo, $estado, $pagina, $porPagina);
        $productos = $this->agregarDatosEdicion($this->agregarSeriesIniciales($listado['productos']));

        return $this->response->setJSON([
            'filas' => view('productos/_filas', ['productos' => $productos]),
            'paginacion' => view('productos/_paginacion', ['paginacion' => $listado]),
            'pagina' => $listado['pagina'],
        ]);
    }

    public function guardar(): RedirectResponse
    {
        $id     = (int) $this->request->getPost('idproducto');
        $actual = $id ? $this->productoModel->find($id) : null;

        if ($id && !$actual) {
            return redirect()->to(base_url('admin/productos'))->with('error', 'El producto no existe.');
        }

        $tipo        = strtoupper((string) $this->request->getPost('tipo'));
        $esProducto  = $tipo === 'PRODUCTO';
        $idCategoria = (int) $this->request->getPost('idcategoria') ?: null;
        $idMarca     = (int) $this->request->getPost('idmarca') ?: null;
        $idUnidad    = (int) $this->request->getPost('idunidad') ?: null;
        $estadoPost  = $this->request->getPost('estado');
        $errores     = [];
        $especificacionesEnviadas = $this->request->getPost('especificaciones_presentes') === '1'
            || $this->request->getPost('especificacion_nombre') !== null
            || $this->request->getPost('especificacion_valor') !== null;
        $especificaciones = $this->normalizarEspecificaciones(
            $this->request->getPost('especificacion_nombre'),
            $this->request->getPost('especificacion_valor'),
            $errores
        );
        $idsEliminar = $this->request->getPost('imagenes_a_eliminar') ?? [];
        if (!is_array($idsEliminar)) {
            $errores[] = 'La selección de fotos por eliminar no es válida.';
            $idsEliminar = [];
        }
        $idsEliminarNormalizados = [];
        foreach ($idsEliminar as $idImagen) {
            if (!is_scalar($idImagen) || !ctype_digit((string) $idImagen) || (int) $idImagen < 1) {
                $errores[] = 'La selección de fotos por eliminar no es válida.';
                continue;
            }
            $idsEliminarNormalizados[] = (int) $idImagen;
        }
        if (count($idsEliminarNormalizados) !== count(array_unique($idsEliminarNormalizados))) {
            $errores[] = 'No repita fotos en la selección de eliminación.';
        }
        if ($idsEliminarNormalizados && !$id) {
            $errores[] = 'No se pueden eliminar fotos de un producto nuevo.';
        }

        $db = db_connect();
        if (!$especificacionesEnviadas && $id) {
            $especificaciones = $db->table('producto_especificaciones')
                ->select('nombre, valor, orden')
                ->where('idproducto', $id)
                ->orderBy('orden')->orderBy('idespecificacion')
                ->get()->getResultArray();
        }
        $galeriaActual = $id
            ? $db->table('producto_imagenes')->where('idproducto', $id)->orderBy('orden')->get()->getResultArray()
            : [];
        $filasEliminar = [];
        if ($idsEliminarNormalizados && $id) {
            $filasEliminar = $db->table('producto_imagenes')
                ->where('idproducto', $id)
                ->whereIn('idproducto_imagen', $idsEliminarNormalizados)
                ->get()->getResultArray();
            if (count($filasEliminar) !== count($idsEliminarNormalizados)) {
                $errores[] = 'Una de las fotos seleccionadas ya no pertenece a este producto.';
            }
        }

        $archivosAdicionales = [];
        $archivosRecibidos = $this->request->getFileMultiple('imagenes') ?? [];
        if (!is_array($archivosRecibidos)) {
            $errores[] = 'No se pudo recibir la galería de imágenes.';
            $archivosRecibidos = [];
        }
        foreach ($archivosRecibidos as $archivoAdicional) {
            if (!$archivoAdicional instanceof UploadedFile) {
                $errores[] = 'Una de las fotos recibidas no es válida.';
                continue;
            }
            if ($archivoAdicional->getError() !== UPLOAD_ERR_NO_FILE) {
                $archivosAdicionales[] = $archivoAdicional;
            }
        }
        $fotosRestantes = count($galeriaActual) - count($filasEliminar);
        if ($fotosRestantes + count($archivosAdicionales) > self::MAX_IMAGENES_ADICIONALES) {
            $errores[] = 'La galería admite hasta ' . self::MAX_IMAGENES_ADICIONALES . ' fotos adicionales.';
        }

        if (!in_array($tipo, self::TIPOS, true)) {
            $errores[] = 'Seleccione un tipo válido (producto, servicio o combo).';
        }

        if ($tipo === 'SERVICIO') {
            $idMarca = null;
        }

        $categoria = $idCategoria ? $this->categoriaModel->find($idCategoria) : null;
        if (!$categoria) {
            $errores[] = 'Seleccione una categoría válida.';
        } elseif ((int) $categoria['estado'] !== 1 && (int) ($actual['idcategoria'] ?? 0) !== $idCategoria) {
            $errores[] = 'La categoría seleccionada está inactiva.';
        }

        if ($tipo !== 'SERVICIO') {
            $marca = $idMarca ? $this->marcaModel->find($idMarca) : null;
            if (!$marca) {
                $errores[] = 'La marca es obligatoria (solo los servicios pueden no tener marca).';
            } elseif ((int) ($marca['estado'] ?? 1) !== 1 && (int) ($actual['idmarca'] ?? 0) !== $idMarca) {
                $errores[] = 'La marca seleccionada está inactiva.';
            }
        }

        if (!$idUnidad || db_connect()->table('unidadesmedida')->where('idunidad', $idUnidad)->countAllResults() === 0) {
            $errores[] = 'Seleccione una unidad de medida válida.';
        }

        $datos = [
            'idcategoria'   => $idCategoria,
            'tipo'          => $tipo,
            'nombre'        => trim((string) $this->request->getPost('nombre')),
            'descripcion'   => trim((string) $this->request->getPost('descripcion')) ?: null,
            'idmarca'       => $idMarca,
            'modelo'        => $tipo === 'SERVICIO' ? null : (trim((string) $this->request->getPost('modelo')) ?: null),
            'codigobarras'  => $tipo === 'SERVICIO' ? null : (trim((string) $this->request->getPost('codigobarras')) ?: null),
            'idunidad'      => $idUnidad,
            'controlastock' => ($esProducto && $this->request->getPost('controlastock')) ? 1 : 0,
            'controlaserie' => ($esProducto && $this->request->getPost('controlaserie')) ? 1 : 0,
            'garantiameses' => (int) $this->request->getPost('garantiameses'),
            'precioventa'   => trim((string) $this->request->getPost('precioventa')) === ''
                ? '0.00' : $this->request->getPost('precioventa'),
            'estado'        => in_array($estadoPost, ['0', '1'], true) ? (int) $estadoPost : 1,
        ];

        $componentes = [];
        if ($tipo === 'COMBO') {
            $json = (string) $this->request->getPost('componentes_combo');
            $entrada = json_decode($json, true);
            if (!is_array($entrada) || !$entrada) {
                $errores[] = 'Agregue al menos un producto o servicio al combo.';
            } else {
                foreach ($entrada as $item) {
                    if (!is_array($item)) {
                        $errores[] = 'Los componentes del combo son inválidos.';
                        continue;
                    }
                    $componenteId = filter_var($item['idproducto'] ?? null, FILTER_VALIDATE_INT);
                    $cantidad = $item['cantidad'] ?? null;
                    if (!$componenteId || !is_scalar($cantidad) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', (string) $cantidad) || (float) $cantidad <= 0) {
                        $errores[] = 'Revise el producto y la cantidad de cada componente.';
                        continue;
                    }
                    if (isset($componentes[$componenteId])) {
                        $errores[] = 'No repita un mismo componente en el combo.';
                        continue;
                    }
                    $registro = $this->productoModel->find($componenteId);
                    if (!$registro || !in_array($registro['tipo'], ['PRODUCTO', 'SERVICIO'], true) || (int) $registro['estado'] !== 1 || $componenteId === $id) {
                        $errores[] = 'Un componente no existe, está inactivo o no es un producto/servicio.';
                        continue;
                    }
                    $componentes[$componenteId] = number_format((float) $cantidad, 2, '.', '');
                }
            }
            if (count($componentes) > 100) {
                $errores[] = 'El combo admite un máximo de 100 componentes.';
            }
            if (!is_numeric($datos['precioventa']) || (float) $datos['precioventa'] <= 0) {
                $errores[] = 'Ingrese un precio de venta del combo mayor que cero.';
            }
        } elseif ($id && ($actual['tipo'] ?? '') === 'COMBO') {
            $errores[] = 'No cambie el tipo de un combo existente; edite sus componentes o desactívelo.';
        }

        $serieInicial = trim((string) $this->request->getPost('serieinicial'));
        if ($serieInicial !== '' && strlen($serieInicial) > 60) {
            $errores[] = 'El número de serie no puede superar 60 caracteres.';
        }
        if ($serieInicial !== '' && !$datos['controlaserie']) {
            $errores[] = 'Active «Lleva número de serie» para registrar una serie.';
        }
        if ($datos['controlaserie'] && !$datos['controlastock']) {
            $errores[] = 'Un producto con número de serie debe controlar stock.';
        }
        if ($id) {
            $datos['idproducto'] = $id;
        }

        if (!$this->productoModel->validate($datos)) {
            $errores = array_merge($errores, array_values($this->productoModel->errors()));
        }

        $archivo = $this->request->getFile('imagen');
        $hayArchivo = $archivo && $archivo->getError() !== UPLOAD_ERR_NO_FILE;
        $hayImagen = $hayArchivo && $archivo->isValid() && !$archivo->hasMoved();
        if ($hayArchivo && !$hayImagen) {
            $errores[] = 'No se pudo recibir la imagen. Compruebe su tamaño y vuelva a intentarlo.';
        }

        if ($hayImagen) {
            $reglasImagen = [
                'imagen' => [
                    'rules'  => 'is_image[imagen]|mime_in[imagen,image/jpg,image/jpeg,image/png,image/webp]|max_size[imagen,2048]',
                    'errors' => [
                        'is_image' => 'El archivo seleccionado no es una imagen válida.',
                        'mime_in'  => 'Formato no admitido. Use JPG, PNG o WEBP.',
                        'max_size' => 'La imagen no debe superar los 2MB.',
                    ],
                ],
            ];

            if (!$this->validate($reglasImagen)) {
                $errores = array_merge($errores, array_values($this->validator->getErrors()));
            }
        }
        foreach ($archivosAdicionales as $archivoAdicional) {
            if (!$this->esImagenAdicionalValida($archivoAdicional)) {
                $errores[] = 'Cada foto adicional debe ser JPG, PNG o WEBP y no superar los 2MB.';
                break;
            }
        }

        if (!empty($errores)) {
            return $this->volverConErrores(array_values(array_unique($errores)));
        }

        $nuevaImagen = null;
        $nuevasImagenesGaleria = [];
        if ($hayImagen || $archivosAdicionales) {
            $directorio = FCPATH . 'uploads/productos';
            if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
                return $this->volverConErrores(['No se pudo preparar la carpeta de imágenes.']);
            }
            try {
                if ($hayImagen) {
                    $nuevaImagen = $archivo->getRandomName();
                    $archivo->move($directorio, $nuevaImagen);
                    $datos['imagen'] = $nuevaImagen;
                }
                foreach ($archivosAdicionales as $archivoAdicional) {
                    $nombreImagen = $archivoAdicional->getRandomName();
                    $archivoAdicional->move($directorio, $nombreImagen);
                    $nuevasImagenesGaleria[] = $nombreImagen;
                }
            } catch (\Throwable $e) {
                foreach (array_filter(array_merge([$nuevaImagen], $nuevasImagenesGaleria)) as $nombreImagen) {
                    $ruta = $directorio . DIRECTORY_SEPARATOR . $nombreImagen;
                    if (is_file($ruta)) unlink($ruta);
                }
                log_message('error', 'Error al subir imágenes del producto: ' . $e->getMessage());
                return $this->volverConErrores(['No se pudo guardar la imagen. Revise los permisos de uploads/productos.']);
            }
        }

        $erroresGuardado = [];
        $db->transBegin();
        try {
            if ($id) {
                $actual = (new ProductoConfiguracionService($db))->validarCambio($id, $datos);
                if ($actual['tipo'] === 'COMBO' && $tipo !== 'COMBO') {
                    throw new \InvalidArgumentException('No cambie el tipo de un combo existente; edite sus componentes o desactívelo.');
                }
            }
            $guardado = $this->productoModel->save($datos);
            if (!$guardado) {
                throw new \RuntimeException('No se pudo guardar el producto.');
            }
            $idGuardado = $id ?: (int) $this->productoModel->getInsertID();
            $db->table('producto_especificaciones')->where('idproducto', $idGuardado)->delete();
            foreach ($especificaciones as $orden => $especificacion) {
                if (!$db->table('producto_especificaciones')->insert([
                    'idproducto' => $idGuardado,
                    'nombre' => $especificacion['nombre'],
                    'valor' => $especificacion['valor'],
                    'orden' => $orden,
                ])) {
                    throw new \RuntimeException('No se pudo guardar una especificación del producto.');
                }
            }
            if ($filasEliminar) {
                $db->table('producto_imagenes')
                    ->where('idproducto', $idGuardado)
                    ->whereIn('idproducto_imagen', $idsEliminarNormalizados)
                    ->delete();
            }
            if ($nuevasImagenesGaleria) {
                $ordenActual = (int) ($db->table('producto_imagenes')->selectMax('orden', 'orden_actual')
                    ->where('idproducto', $idGuardado)->get()->getRowArray()['orden_actual'] ?? -1);
                foreach ($nuevasImagenesGaleria as $nombreImagen) {
                    if (!$db->table('producto_imagenes')->insert([
                        'idproducto' => $idGuardado,
                        'imagen' => $nombreImagen,
                        'orden' => ++$ordenActual,
                    ])) {
                        throw new \RuntimeException('No se pudo guardar una foto de la galería.');
                    }
                }
            }
            if ($serieInicial !== '') {
                $serieExistente = $db->table('series')->where('idproducto', $idGuardado)
                    ->where('numeroserie', $serieInicial)->get()->getRowArray();
                if (!$serieExistente) {
                    if (!$db->table('series')->insert([
                        'idproducto' => $idGuardado,
                        'numeroserie' => $serieInicial,
                        'idlocal' => null,
                        'iddetcompra' => null,
                        'estado' => 'EN_STOCK',
                    ])) {
                        throw new \RuntimeException('No se pudo registrar la serie inicial.');
                    }
                }
            }
            if ($tipo === 'COMBO') {
                $db->table('combo_detalle')->where('idcombo', $idGuardado)->delete();
                foreach ($componentes as $componenteId => $cantidad) {
                    if (!$db->table('combo_detalle')->insert([
                        'idcombo' => $idGuardado,
                        'idproducto' => $componenteId,
                        'cantidad' => $cantidad,
                    ])) {
                        throw new \RuntimeException('No se pudo guardar un componente del combo.');
                    }
                }
            }
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Error de base de datos.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            if ($e instanceof \InvalidArgumentException) {
                $erroresGuardado[] = $e->getMessage();
            }
            log_message($e instanceof \InvalidArgumentException ? 'warning' : 'error', 'Error al guardar producto: ' . $e->getMessage());
            $guardado = false;
        }

        if (!$guardado) {
            foreach (array_filter(array_merge([$nuevaImagen], $nuevasImagenesGaleria)) as $nombreImagen) {
                $ruta = FCPATH . 'uploads/productos/' . $nombreImagen;
                if (is_file($ruta)) unlink($ruta);
            }

            $mensajes = array_values($this->productoModel->errors());
            return $this->volverConErrores($erroresGuardado ?: ($mensajes ?: ['No se pudo guardar el producto. Revise los datos e intente nuevamente.']));
        }

        if ($nuevaImagen && !empty($actual['imagen'])) {
            $rutaVieja = FCPATH . 'uploads/productos/' . basename($actual['imagen']);
            if (is_file($rutaVieja)) {
                unlink($rutaVieja);
            }
        }
        foreach ($filasEliminar as $filaImagen) {
            $ruta = FCPATH . 'uploads/productos/' . basename($filaImagen['imagen']);
            if (is_file($ruta)) unlink($ruta);
        }

        $mensaje = $id ? 'Producto actualizado correctamente.' : 'Producto registrado correctamente.';
        return redirect()->to(base_url('admin/productos'))->with('mensaje', $mensaje);
    }

    public function cambiarEstado($id = null): RedirectResponse
    {
        $producto = $this->productoModel->find($id);

        if (!$producto) {
            return redirect()->to(base_url('admin/productos'))->with('error', 'El producto no existe.');
        }

        $nuevoEstado = ((int) $producto['estado'] === 1) ? 0 : 1;
        $this->productoModel->update($id, ['estado' => $nuevoEstado]);

        return redirect()->to(base_url('admin/productos'))->with('mensaje', 'Estado del producto actualizado.');
    }

    private function volverConErrores(array $errores): RedirectResponse
    {
        $form = array_intersect_key($this->request->getPost(), array_flip(self::CAMPOS_FORM));
        if (($form['especificaciones_presentes'] ?? null) === '1') {
            $form['especificacion_nombre'] = is_array($form['especificacion_nombre'] ?? null)
                ? $form['especificacion_nombre']
                : [];
            $form['especificacion_valor'] = is_array($form['especificacion_valor'] ?? null)
                ? $form['especificacion_valor']
                : [];
        }
        $id = (int) ($form['idproducto'] ?? 0);
        if ($id > 0 && ($producto = $this->productoModel->find($id))) {
            $form = array_merge($producto, $form);
            $db = db_connect();
            $form['imagenes_adicionales'] = $db->table('producto_imagenes')
                ->select('idproducto_imagen, imagen, orden')
                ->where('idproducto', $id)
                ->orderBy('orden')->orderBy('idproducto_imagen')
                ->get()->getResultArray();
            $form['especificaciones'] = $db->table('producto_especificaciones')
                ->select('nombre, valor, orden')
                ->where('idproducto', $id)
                ->orderBy('orden')->orderBy('idespecificacion')
                ->get()->getResultArray();
        }

        return redirect()->to(base_url('admin/productos'))
            ->with('errors', $errores)
            ->with('form', $form);
    }

    private function normalizarEspecificaciones($nombres, $valores, array &$errores): array
    {
        if ($nombres === null && $valores === null) {
            return [];
        }
        if (!is_array($nombres) || !is_array($valores) || count($nombres) !== count($valores)) {
            $errores[] = 'Las especificaciones recibidas no tienen un formato válido.';
            return [];
        }
        if (count($nombres) > self::MAX_ESPECIFICACIONES) {
            $errores[] = 'Se admite un máximo de ' . self::MAX_ESPECIFICACIONES . ' especificaciones por producto.';
        }

        $resultado = [];
        $nombresVistos = [];
        foreach ($nombres as $indice => $nombreEntrada) {
            $valorEntrada = $valores[$indice] ?? null;
            if (!is_scalar($nombreEntrada) || !is_scalar($valorEntrada)) {
                $errores[] = 'Cada especificación debe tener un nombre y un valor válidos.';
                continue;
            }
            $nombre = trim((string) $nombreEntrada);
            $valor = trim((string) $valorEntrada);
            if ($nombre === '' && $valor === '') {
                continue;
            }
            if ($nombre === '' || $valor === '') {
                $errores[] = 'Complete el nombre y el valor de cada especificación.';
                continue;
            }
            if (mb_strlen($nombre, 'UTF-8') > 80 || mb_strlen($valor, 'UTF-8') > 500) {
                $errores[] = 'El nombre admite hasta 80 caracteres y el valor hasta 500.';
                continue;
            }
            $clave = mb_strtolower($nombre, 'UTF-8');
            if (isset($nombresVistos[$clave])) {
                $errores[] = 'No repita el nombre de una especificación.';
                continue;
            }
            $nombresVistos[$clave] = true;
            $resultado[] = ['nombre' => $nombre, 'valor' => $valor];
        }

        return array_slice($resultado, 0, self::MAX_ESPECIFICACIONES);
    }

    private function esImagenAdicionalValida(UploadedFile $archivo): bool
    {
        if (!$archivo->isValid() || $archivo->hasMoved() || $archivo->getSize() > self::MAX_TAMANO_IMAGEN) {
            return false;
        }
        $imagen = @getimagesize($archivo->getTempName());
        return is_array($imagen) && in_array($imagen['mime'] ?? '', self::TIPOS_IMAGEN, true);
    }

    private function agregarSeriesIniciales(array $productos): array
    {
        if (!$productos) return $productos;
        $db = db_connect();
        foreach ($productos as &$producto) {
            $fila = $db->table('series')->select('numeroserie')
                ->where('idproducto', $producto['idproducto'])
                ->where('iddetcompra', null)->where('idlocal', null)
                ->orderBy('idserie', 'ASC')->get(1)->getRowArray();
            $producto['serieinicial'] = $fila['numeroserie'] ?? '';
        }
        unset($producto);
        return $productos;
    }

    private function agregarDatosEdicion(array $productos): array
    {
        if (!$productos) return $productos;

        $ids = array_values(array_unique(array_map(
            static fn($producto) => (int) $producto['idproducto'],
            $productos
        )));
        $db = db_connect();
        $imagenesPorProducto = [];
        foreach ($db->table('producto_imagenes')
            ->whereIn('idproducto', $ids)
            ->orderBy('orden')->orderBy('idproducto_imagen')
            ->get()->getResultArray() as $imagen) {
            $imagenesPorProducto[(int) $imagen['idproducto']][] = $imagen;
        }

        $especificacionesPorProducto = [];
        foreach ($db->table('producto_especificaciones')
            ->whereIn('idproducto', $ids)
            ->orderBy('orden')->orderBy('idespecificacion')
            ->get()->getResultArray() as $especificacion) {
            $especificacionesPorProducto[(int) $especificacion['idproducto']][] = $especificacion;
        }

        foreach ($productos as &$producto) {
            $id = (int) $producto['idproducto'];
            $producto['imagenes_adicionales'] = $imagenesPorProducto[$id] ?? [];
            $producto['especificaciones'] = $especificacionesPorProducto[$id] ?? [];
        }
        unset($producto);

        return $productos;
    }

    private function obtenerComponentesCombos(): array
    {
        $resultado = [];
        $filas = db_connect()->table('combo_detalle')->select('idcombo, idproducto, cantidad')->get()->getResultArray();
        foreach ($filas as $fila) {
            $resultado[(int) $fila['idcombo']][] = [
                'idproducto' => (int) $fila['idproducto'],
                'cantidad' => $fila['cantidad'],
            ];
        }
        return $resultado;
    }

    private function obtenerUnidades(): array
    {
        $unidades = [];

        foreach (db_connect()->table('unidadesmedida')->get()->getResultArray() as $fila) {
            $etiqueta = '';
            foreach (['unidad', 'nombre', 'descripcion', 'abreviatura', 'simbolo'] as $col) {
                if (!empty($fila[$col])) {
                    $etiqueta = $fila[$col];
                    break;
                }
            }

            $unidades[] = [
                'idunidad' => (int) $fila['idunidad'],
                'etiqueta' => $etiqueta ?: 'Unidad #' . $fila['idunidad'],
            ];
        }

        return $unidades;
    }
}
