<?php

namespace App\Services\Sat;

use App\Enums\SatCfdiEstado;
use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente del servicio público ConsultaCFDIService del SAT (SOAP, sin credenciales).
 */
final class SatCfdiStatusClient
{
    private const SOAP_ACTION = 'http://tempuri.org/IConsultaCFDIService/Consulta';

    /**
     * @throws SatServiceUnavailableException
     */
    public function consult(string $expression): SatCfdiStatus
    {
        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/">'
            .'<s:Body><Consulta xmlns="http://tempuri.org/">'
            .'<expresionImpresa><![CDATA['.$expression.']]></expresionImpresa>'
            .'</Consulta></s:Body></s:Envelope>';

        try {
            $response = Http::timeout((int) config('expense_reports.sat.timeout_seconds'))
                ->withHeaders(['SOAPAction' => '"'.self::SOAP_ACTION.'"'])
                ->withBody($envelope, 'text/xml; charset=utf-8')
                ->post((string) config('expense_reports.sat.consulta_url'));
        } catch (ConnectionException $e) {
            throw new SatServiceUnavailableException('El SAT no respondió: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new SatServiceUnavailableException('El SAT respondió con HTTP '.$response->status().'.');
        }

        return $this->parse($response->body());
    }

    /**
     * @throws SatServiceUnavailableException
     */
    public function parse(string $body): SatCfdiStatus
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $body !== '' && $document->loadXML($body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new SatServiceUnavailableException('La respuesta del SAT no es XML válido.');
        }

        $estado = SatCfdiEstado::fromSatText($this->text($document, 'Estado') ?? '');
        if ($estado === null) {
            throw new SatServiceUnavailableException('La respuesta del SAT no trae un estado reconocible.');
        }

        $efosCode = $this->text($document, 'ValidacionEFOS');

        return new SatCfdiStatus(
            estado: $estado,
            // 200 y 201 significan que el emisor no está en la lista de EFOS.
            efos: $efosCode === null || $efosCode === '' ? null : ! in_array($efosCode, ['200', '201'], true),
            esCancelable: $this->text($document, 'EsCancelable'),
            estatusCancelacion: $this->text($document, 'EstatusCancelacion'),
        );
    }

    private function text(DOMDocument $document, string $localName): ?string
    {
        $node = $document->getElementsByTagNameNS('*', $localName)->item(0);

        return $node !== null ? trim($node->textContent) : null;
    }
}
