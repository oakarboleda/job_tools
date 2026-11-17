import importlib
import pkgutil
from types import ModuleType


def load_all_sources() -> list[ModuleType]:
    modules: list[ModuleType] = []
    for _, module_name, is_pkg in sorted(pkgutil.iter_modules(__path__)):
        if is_pkg or module_name.startswith("_"):
            continue
        mod = importlib.import_module(f"{__name__}.{module_name}")
        if hasattr(mod, "fetch") and hasattr(mod, "SOURCE_NAME"):
            modules.append(mod)
    return modules
