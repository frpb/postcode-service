<?php

namespace App\Controller;

use App\Postcode\ImportException;
use App\Postcode\PostcodeDatabase;
use App\Postcode\PostcodeFileReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AdminController extends AbstractController
{
    public function __construct(
        private readonly PostcodeDatabase $database,
        private readonly PostcodeFileReader $reader,
    ) {
    }

    #[Route('/admin', name: 'admin', methods: ['GET'])]
    public function index(): Response
    {
        return $this->page();
    }

    #[Route('/admin', name: 'admin_import', methods: ['POST'])]
    public function import(Request $request): Response
    {
        $file = $request->files->get('file');

        // PHP drops the whole form, including the CSRF token, if it exceeds post_max_size
        if (!$file instanceof UploadedFile && !$request->request->count()) {
            return $this->page(error: 'Es wurde keine Datei übertragen, oder sie ist zu groß.');
        }
        if (!$this->isCsrfTokenValid('admin_import', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        if (!$file instanceof UploadedFile) {
            return $this->page(error: 'Bitte eine Datei auswählen.');
        }
        if (!$file->isValid()) {
            return $this->page(error: 'Die Datei konnte nicht hochgeladen werden, vermutlich ist sie zu groß.');
        }

        try {
            $result = $this->database->replaceAll($this->reader->read($file->getPathname()), $request->request->getBoolean('force'));
        } catch (ImportException $e) {
            return $this->page(error: $e->getMessage().' Es wurde nichts geändert.');
        }

        return $this->page(success: \sprintf('%d Einträge importiert (vorher %d).', $result['after'], $result['before']));
    }

    private function page(?string $success = null, ?string $error = null): Response
    {
        return $this->render('admin/index.html.twig', [
            'count' => $this->database->countEntries(),
            'success' => $success,
            'error' => $error,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
