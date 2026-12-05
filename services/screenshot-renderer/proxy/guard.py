import asyncio
import ipaddress
import socket
from collections.abc import Awaitable, Callable


class DestinationDenied(Exception):
    pass


Resolver = Callable[[str, int], Awaitable[list[str]]]
Connector = Callable[[str, int], Awaitable[object]]
IPV6_GLOBAL_UNICAST = ipaddress.ip_network("2000::/3")
IPV6_SPECIAL = tuple(
    ipaddress.ip_network(network)
    for network in (
        "2001::/23",
        "2001:db8::/32",
        "2002::/16",
        "3fff::/20",
    )
)


async def system_resolver(host: str, port: int) -> list[str]:
    try:
        literal = ipaddress.ip_address(host)
        return [str(literal)]
    except ValueError:
        pass

    loop = asyncio.get_running_loop()
    records = await loop.getaddrinfo(host, port, type=socket.SOCK_STREAM)
    return list(dict.fromkeys(record[4][0] for record in records))


def public_ip(value: str) -> ipaddress.IPv4Address | ipaddress.IPv6Address:
    try:
        address = ipaddress.ip_address(value)
    except ValueError as error:
        raise DestinationDenied("invalid address") from error

    if isinstance(address, ipaddress.IPv6Address) and address.ipv4_mapped is not None:
        raise DestinationDenied("IPv4-mapped IPv6 is not allowed")

    global_unicast = address.is_global

    if isinstance(address, ipaddress.IPv6Address):
        global_unicast = global_unicast and address in IPV6_GLOBAL_UNICAST
        global_unicast = global_unicast and not any(address in network for network in IPV6_SPECIAL)

    if not global_unicast or address.is_multicast or address.is_reserved:
        raise DestinationDenied("destination is not globally routable")

    return address


async def resolve_public_ip(
    host: str,
    port: int,
    resolver: Resolver = system_resolver,
) -> str:
    try:
        addresses = await resolver(host, port)
    except Exception as error:
        raise DestinationDenied("DNS resolution failed") from error

    if not addresses:
        raise DestinationDenied("DNS returned no addresses")

    validated = [public_ip(address) for address in addresses]

    if len(set(validated)) != len(validated):
        raise DestinationDenied("DNS returned duplicate addresses")

    return str(validated[0])


async def connect_pinned(
    host: str,
    port: int,
    resolver: Resolver = system_resolver,
    connector: Connector | None = None,
) -> tuple[object, str]:
    address = await resolve_public_ip(host, port, resolver)

    if connector is None:
        connector = _connect

    connection = await connector(address, port)

    return connection, address


async def _connect(address: str, port: int) -> object:
    reader, writer = await asyncio.open_connection(address, port)

    return reader, writer
